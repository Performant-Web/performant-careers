<?php
/**
 * Plugin entry point.
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		( new PostType() )->hook();
		( new Lifecycle() )->hook();
		( new Expiry() )->hook();
		( new Templates() )->hook();
		( new ListBlock() )->hook();
		( new ListShortcode() )->hook();
		( new JobData\Printer() )->hook();
		( new Indexing\Settings() )->hook();
		( new Indexing\Notifier() )->hook();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfcareers_loaded' );
	}
}
