<?php
/**
 * The "Job list" block: open jobs, newest first, server-rendered (SPEC §8 F2, §9 ListBlock).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use WP_Post;
use WP_Query;

/**
 * Registers the block and renders its list. No script or stylesheet on the front end: plain classes the theme styles.
 */
final class ListBlock {

	const NAME = 'performant-careers/job-list';

	const DEFAULT_EMPTY = 'No open positions.';

	/**
	 * Hook into WordPress.
	 */
	public function hook(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block from its block.json; the editor script is declared there and loads only in the editor.
	 */
	public function register(): void {
		register_block_type(
			PERFCAREERS_DIR . '/blocks/job-list',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The block's render callback.
	 *
	 * @param array<string,mixed>|mixed $attributes Block attributes.
	 * @return string Escaped HTML.
	 */
	public static function render( $attributes ): string {
		return self::render_list( is_array( $attributes ) ? $attributes : array(), time() );
	}

	/**
	 * The list of jobs open at a moment, or the empty text.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param int                 $now        Unix time. Tests pass a frozen value.
	 * @return string Escaped HTML.
	 */
	public static function render_list( array $attributes, int $now ): string {
		$type     = self::employment_type( $attributes );
		$category = self::category( $attributes );
		$jobs     = null === $type || null === $category ? array() : self::open_jobs( $type, $category, $now );
		$items    = '';
		foreach ( $jobs as $post ) {
			$items .= self::item( $post );
		}
		if ( '' === $items ) {
			return '<p class="perfcareers-list__empty">' . esc_html( self::empty_text( $attributes ) ) . '</p>';
		}
		return '<ul class="perfcareers-list">' . $items . '</ul>';
	}

	/**
	 * The author's employment type (F7): '' for every type, one of Fields::EMPLOYMENT_TYPES, or null for a value
	 * no job can have. Trimmed and upper-cased, so a hand-typed "full_time" matches. Never read from the URL.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function employment_type( array $attributes ): ?string {
		$raw = $attributes['employmentType'] ?? '';
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$type = strtoupper( trim( $raw ) );
		return '' === $type || in_array( $type, Fields::EMPLOYMENT_TYPES, true ) ? $type : null;
	}

	/**
	 * The author's category slug (F9): '' for every category, else the slug through sanitize_title(), or null for a
	 * value no slug can be. Never read from the URL.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	public static function category( array $attributes ): ?string {
		$raw = $attributes['category'] ?? '';
		if ( ! is_string( $raw ) ) {
			return null;
		}
		$raw  = trim( $raw );
		$slug = sanitize_title( $raw );
		if ( '' === $slug ) {
			return '' === $raw ? '' : null;
		}
		return $slug;
	}

	/**
	 * Published jobs, newest first, with no listing limit (SPEC P3); closed ones dropped on the primed meta.
	 * One query for the posts and one for their meta (SPEC §10), filtered by type and category in that same query.
	 *
	 * @param string $type     One of Fields::EMPLOYMENT_TYPES, or '' for every type.
	 * @param string $category A category slug, or '' for every category.
	 * @param int    $now      Unix time.
	 * @return WP_Post[]
	 */
	private static function open_jobs( string $type, string $category, int $now ): array {
		$args = array(
			'post_type'              => PostType::TYPE,
			'post_status'            => 'publish',
			'has_password'           => false,
			'orderby'                => 'date',
			'order'                  => 'DESC',
			'posts_per_page'         => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- No listing limit (SPEC P3).
			'no_found_rows'          => true,
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => false,
		);
		if ( '' !== $type ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One indexed key, in the one jobs query (SPEC §10).
			$args['meta_query'] = array(
				array(
					'key'     => Fields::EMPLOYMENT_TYPE,
					'value'   => $type,
					'compare' => '=',
				),
			);
		}
		$query = self::run_query( $args, $category );
		$posts = array_filter( (array) $query->posts, static fn( $post ): bool => $post instanceof WP_Post );
		return array_values( array_filter( $posts, static fn( WP_Post $post ): bool => Expiry::is_open( $post, $now ) ) );
	}

	/**
	 * Run the jobs query, limited to the jobs that have the category themselves (not its children) when one is set.
	 * The condition is a subquery in the same SQL: core's tax_query would look the slug up in a query of its own
	 * on a cold cache (SPEC §10, at most two queries for the list).
	 *
	 * @param array<string,mixed> $args     WP_Query arguments.
	 * @param string              $category A category slug, or '' for every category.
	 */
	private static function run_query( array $args, string $category ): WP_Query {
		$query = new WP_Query();
		if ( '' === $category ) {
			$query->query( $args );
			return $query;
		}
		$filter = static function ( $where, $current ) use ( $query, $category ) {
			return $current === $query ? $where . self::category_where( $category ) : $where;
		};
		add_filter( 'posts_where', $filter, 10, 2 );
		$query->query( $args );
		remove_filter( 'posts_where', $filter, 10 );
		return $query;
	}

	/**
	 * The SQL condition: the post has the term with this slug in the category taxonomy.
	 *
	 * @param string $category A category slug.
	 */
	private static function category_where( string $category ): string {
		global $wpdb;
		return $wpdb->prepare(
			" AND {$wpdb->posts}.ID IN ( SELECT tr.object_id FROM {$wpdb->term_relationships} tr"
			. " INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id"
			. " INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id"
			. ' WHERE tt.taxonomy = %s AND t.slug = %s )',
			PostType::CATEGORY,
			$category
		);
	}

	/**
	 * One job: its linked title, then "Remote" or its place when set.
	 *
	 * @param WP_Post $post The job.
	 * @return string Escaped HTML.
	 */
	private static function item( WP_Post $post ): string {
		$html  = '<a href="' . esc_url( (string) get_permalink( $post ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a>';
		$place = Templates::place( $post );
		if ( '' !== $place ) {
			$html .= ' <span class="perfcareers-list__place">' . esc_html( $place ) . '</span>';
		}
		return '<li class="perfcareers-list__item">' . $html . '</li>';
	}

	/**
	 * The editor's empty text, translated when it is the default or left blank.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 */
	private static function empty_text( array $attributes ): string {
		$text = isset( $attributes['emptyText'] ) && is_string( $attributes['emptyText'] ) ? trim( $attributes['emptyText'] ) : '';
		if ( '' === $text || self::DEFAULT_EMPTY === $text ) {
			return __( 'No open positions.', 'performant-careers' );
		}
		return $text;
	}
}
