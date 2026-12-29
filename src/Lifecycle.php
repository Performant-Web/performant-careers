<?php
/**
 * Activation and deactivation (SPEC §9 Lifecycle, §11, §14). Uninstall is separate.
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use WP_Site;

/**
 * Flushes rewrite rules and re-schedules expiry events on activation; clears events on deactivation. Touches no job data.
 */
final class Lifecycle {

	const EXPIRE_HOOK = 'perfcareers_expire';

	const INDEXING_PING_HOOK = 'perfcareers_indexing_ping';

	/**
	 * Hook the new-site handler. Runs on every load, so a site created while the plugin is network active is covered.
	 */
	public function hook(): void {
		add_action( 'wp_initialize_site', array( $this, 'initialize_site' ) );
		add_action( 'upgrader_process_complete', array( $this, 'plugin_updated' ), 10, 2 );
	}

	/**
	 * An update does not run activation, so re-schedule expiry events here. Only an update of this plugin does anything.
	 *
	 * @param mixed               $upgrader   The upgrader (unused).
	 * @param array<string,mixed> $hook_extra What was updated.
	 */
	public function plugin_updated( $upgrader, $hook_extra ): void {
		if ( ! self::is_our_update( (array) $hook_extra ) ) {
			return;
		}
		if ( is_multisite() && is_plugin_active_for_network( plugin_basename( PERFCAREERS_FILE ) ) ) {
			self::each_site( array( Expiry::class, 'schedule_all' ) );
			return;
		}
		Expiry::schedule_all();
	}

	/**
	 * True when a plugin update names this plugin, in bulk ('plugins') or single ('plugin') form.
	 *
	 * @param array<string,mixed> $extra The upgrader's hook_extra.
	 */
	private static function is_our_update( array $extra ): bool {
		if ( 'update' !== ( $extra['action'] ?? '' ) || 'plugin' !== ( $extra['type'] ?? '' ) ) {
			return false;
		}
		$plugins = $extra['plugins'] ?? array( $extra['plugin'] ?? '' );
		return in_array( plugin_basename( PERFCAREERS_FILE ), (array) $plugins, true );
	}

	/**
	 * Activation callback.
	 *
	 * @param bool $network_wide True for a network activation.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::each_site( array( self::class, 'activate_site' ) );
			return;
		}
		// The type registers on init, which has already run in this request without our rules.
		( new PostType() )->register();
		flush_rewrite_rules( false );
		Expiry::schedule_all();
	}

	/**
	 * Deactivation callback. Only events go; no data is touched.
	 *
	 * @param bool $network_wide True for a network deactivation.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			self::each_site( array( self::class, 'clear_events' ) );
			return;
		}
		self::clear_events();
	}

	/**
	 * A site created later gets fresh rules, when the plugin is network active.
	 *
	 * @param WP_Site $site The new site.
	 */
	public function initialize_site( $site ): void {
		if ( ! is_plugin_active_for_network( plugin_basename( PERFCAREERS_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::reset_rules();
		restore_current_blog();
	}

	/**
	 * Network activation, per site: fresh rules on the next load, and the events deactivation removed.
	 */
	private static function activate_site(): void {
		self::reset_rules();
		Expiry::schedule_all();
	}

	/**
	 * Make the current site rebuild its rewrite rules on its next load.
	 */
	private static function reset_rules(): void {
		delete_option( 'rewrite_rules' );
	}

	/**
	 * Remove the expiry and pending Indexing API ping events on the current site. Nothing is sent.
	 */
	private static function clear_events(): void {
		wp_unschedule_hook( self::EXPIRE_HOOK );
		wp_unschedule_hook( self::INDEXING_PING_HOOK );
	}

	/**
	 * Run a callback on every site, in blog_id order.
	 *
	 * @param callable $callback Called with the site switched in.
	 */
	private static function each_site( callable $callback ): void {
		$ids = get_sites(
			array(
				'fields'  => 'ids',
				'number'  => 0,
				'orderby' => 'id',
				'order'   => 'ASC',
			)
		);
		foreach ( $ids as $id ) {
			switch_to_blog( (int) $id );
			$callback();
			restore_current_blog();
		}
	}
}
