<?php
/**
 * Uninstall: removes jobs, their fields, the scheduled events and the option, unless "Keep data" is
 * ticked, site by site on multisite (SPEC §14).
 *
 * @package Performant\Careers
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// No plugin classes are loaded on uninstall, so the names are written out here.
$perfcareers_uninstall_site = static function () {
	global $wpdb;

	wp_unschedule_hook( 'perfcareers_expire' );

	if ( get_option( 'perfcareers_keep_data' ) ) {
		return;
	}

	// Batches of 100, so a large site finishes. Revisions go with their job.
	do {
		$ids = get_posts(
			array(
				'post_type'      => 'perfcareers_job',
				'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft', 'inherit' ),
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	} while ( ! empty( $ids ) );

	// Any field left on a post that is not a job.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'perfcareers_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A one-off cleanup.

	delete_option( 'perfcareers_keep_data' );
};

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $perfcareers_blog_id ) {
		switch_to_blog( (int) $perfcareers_blog_id );
		$perfcareers_uninstall_site();
		restore_current_blog();
	}
} else {
	$perfcareers_uninstall_site();
}
