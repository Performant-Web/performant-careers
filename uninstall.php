<?php
/**
 * Uninstall: removes jobs, their fields, the categories and the options, unless "Keep data" is ticked, site by site on
 * multisite (SPEC §14). Scheduled events and the Google Indexing API key always go.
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
	wp_unschedule_hook( 'perfcareers_indexing_ping' );
	// A secret is never left behind, even with "Keep data" (STANDARDS §3).
	delete_option( 'perfcareers_indexing_key' );

	if ( get_option( 'perfcareers_keep_data' ) ) {
		return;
	}

	// Registered first, so deleting a job also removes its category links and get_terms() finds the terms.
	register_taxonomy(
		'perfcareers_category',
		'perfcareers_job',
		array(
			'hierarchical' => true,
			'public'       => false,
			'rewrite'      => false,
		)
	);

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

	// Categories, in batches of 100; wp_delete_term() also removes any link left to a post that is not a job.
	do {
		$term_ids = get_terms(
			array(
				'taxonomy'   => 'perfcareers_category',
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 100,
				'orderby'    => 'term_id',
			)
		);
		$deleted  = 0;
		foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
			if ( true === wp_delete_term( (int) $term_id, 'perfcareers_category' ) ) {
				++$deleted;
			}
		}
	} while ( $deleted > 0 ); // Stops when none is left, or none could be deleted.
	unregister_taxonomy( 'perfcareers_category' );
	// WordPress caches the term hierarchy in an option and writes it again after each delete.
	delete_option( 'perfcareers_category_children' );

	// Any field left on a post that is not a job.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'perfcareers_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- A one-off cleanup.

	delete_option( 'perfcareers_indexing_enabled' );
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
