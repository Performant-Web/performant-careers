<?php
/**
 * The single job page: details, apply link, closed state and the theme override (SPEC §8 F3, F5, §9 Templates).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use WP_Post;

/**
 * Appends the job's details to its content on its own page. No script and no stylesheet: plain classes the theme styles.
 *
 * A theme with single-perfcareers_job.php, or a block template of that name, is used by core's template hierarchy;
 * then nothing is appended, and the theme can print the block itself with Templates::details().
 */
final class Templates {

	const TEMPLATE = 'single-' . PostType::TYPE;

	/**
	 * Hook into WordPress.
	 */
	public function hook(): void {
		add_filter( 'the_content', array( $this, 'filter_content' ) );
	}

	/**
	 * Append the details on the main query's job page, inside the loop, unless the theme has its own template.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function filter_content( $content ) {
		if ( ! is_singular( PostType::TYPE ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post instanceof WP_Post || PostType::TYPE !== $post->post_type || post_password_required( $post ) || self::theme_overrides() ) {
			return $content;
		}
		return $content . self::details( $post );
	}

	/**
	 * Whether the theme has its own single job template (F3), as a PHP file or a block template.
	 */
	public static function theme_overrides(): bool {
		if ( '' !== locate_template( self::TEMPLATE . '.php' ) ) {
			return true;
		}
		return wp_is_block_theme() && null !== get_block_template( get_stylesheet() . '//' . self::TEMPLATE );
	}

	/**
	 * The details block: the facts, then the apply link, or the closed notice once the end date has passed.
	 *
	 * @param WP_Post  $post The job.
	 * @param int|null $now  Unix time; null for now. Tests pass a frozen value.
	 * @return string Escaped HTML.
	 */
	public static function details( WP_Post $post, ?int $now = null ): string {
		$closed = self::is_closed( $post, $now ?? time() );
		$items  = self::facts( $post, ! $closed );

		$html = '<div class="perfcareers-job">';
		if ( $items ) {
			$html .= '<ul class="perfcareers-job__meta"><li>' . implode( '</li><li>', array_map( 'esc_html', $items ) ) . '</li></ul>';
		}
		if ( $closed ) {
			$html .= '<p class="perfcareers-closed">' . esc_html__( 'This position is closed', 'performant-careers' ) . '</p>';
		} else {
			$html .= self::apply( (string) get_post_meta( $post->ID, Fields::APPLY, true ) );
		}
		return $html . '</div>';
	}

	/**
	 * Closed: a published job past its end date. Drafts, previews and private jobs keep core's behaviour.
	 *
	 * @param WP_Post $post The job.
	 * @param int     $now  Unix time.
	 */
	private static function is_closed( WP_Post $post, int $now ): bool {
		return 'publish' === $post->post_status && '' === $post->post_password && ! Expiry::is_open( $post, $now );
	}

	/**
	 * The facts a visitor reads, as plain text: organisation, location, employment type, salary, apply-by date.
	 *
	 * @param WP_Post $post     The job.
	 * @param bool    $is_open  Whether to show the apply-by date.
	 * @return string[]
	 */
	private static function facts( WP_Post $post, bool $is_open ): array {
		$meta  = static function ( string $key ) use ( $post ): string {
			return (string) get_post_meta( $post->ID, $key, true );
		};
		$types = self::employment_types();
		$items = array(
			$meta( Fields::ORGANISATION ),
			self::location( $meta ),
			$types[ $meta( Fields::EMPLOYMENT_TYPE ) ] ?? '',
			self::salary( $meta ),
		);

		$closes = Expiry::closes_at( $post );
		if ( $is_open && null !== $closes ) {
			/* translators: %s: the closing date. */
			$items[] = sprintf( __( 'Apply by %s', 'performant-careers' ), wp_date( (string) get_option( 'date_format' ), $closes - 1 ) );
		}
		return array_values( array_filter( $items, array( self::class, 'is_set' ) ) );
	}

	/**
	 * Where the job is, in words: "Remote", the place, or ''. The Job list shows it after the title.
	 *
	 * @param WP_Post $post The job.
	 */
	public static function place( WP_Post $post ): string {
		return self::location(
			static function ( string $key ) use ( $post ): string {
				return (string) get_post_meta( $post->ID, $key, true );
			}
		);
	}

	/**
	 * "Remote", or the place joined from its parts.
	 *
	 * @param callable(string):string $meta Reads one meta value.
	 */
	private static function location( callable $meta ): string {
		if ( '1' === $meta( Fields::REMOTE ) ) {
			return __( 'Remote', 'performant-careers' );
		}
		$parts = array( $meta( Fields::LOCATION ), $meta( Fields::REGION ), $meta( Fields::COUNTRY ) );
		return implode( ', ', array_filter( $parts, array( self::class, 'is_set' ) ) );
	}

	/**
	 * "GBP 30,000–40,000 per year", or '' when no amount is set.
	 *
	 * @param callable(string):string $meta Reads one meta value.
	 */
	private static function salary( callable $meta ): string {
		$amounts = array_filter( array( $meta( Fields::SALARY_MIN ), $meta( Fields::SALARY_MAX ) ), array( self::class, 'is_set' ) );
		if ( ! $amounts ) {
			return '';
		}
		$amounts = array_unique( array_map( static fn( string $amount ): string => number_format_i18n( (float) $amount, str_contains( $amount, '.' ) ? 2 : 0 ), $amounts ) );
		$text    = trim( $meta( Fields::SALARY_CURRENCY ) . ' ' . implode( '–', $amounts ) );
		$units   = self::salary_units();
		$unit    = $units[ $meta( Fields::SALARY_UNIT ) ] ?? '';
		return '' === $unit ? $text : $text . ' ' . $unit;
	}

	/**
	 * The apply link (F3). A mailto: link is followed by the address as text, so it can be copied.
	 *
	 * @param string $link Stored apply link, clean from Fields::apply_link().
	 * @return string Escaped HTML, or '' without a link.
	 */
	private static function apply( string $link ): string {
		$url = esc_url( $link, array( 'http', 'https', 'mailto' ) );
		if ( '' === $url ) {
			return '';
		}
		$html = '<a class="perfcareers-apply" href="' . $url . '" rel="noopener">' . esc_html__( 'Apply', 'performant-careers' ) . '</a>';
		if ( 0 === strncasecmp( $link, 'mailto:', 7 ) ) {
			/* translators: %s: email address. */
			$html .= ' ' . esc_html( sprintf( __( 'or email %s', 'performant-careers' ), substr( $link, 7 ) ) );
		}
		return '<p>' . $html . '</p>';
	}

	/**
	 * Whether a text value is not empty; '0' counts as set.
	 *
	 * @param string $value Text.
	 */
	private static function is_set( string $value ): bool {
		return '' !== $value;
	}

	/**
	 * Employment types in words.
	 *
	 * @return array<string,string>
	 */
	private static function employment_types(): array {
		return array(
			'FULL_TIME'  => __( 'Full time', 'performant-careers' ),
			'PART_TIME'  => __( 'Part time', 'performant-careers' ),
			'CONTRACTOR' => __( 'Contractor', 'performant-careers' ),
			'TEMPORARY'  => __( 'Temporary', 'performant-careers' ),
			'INTERN'     => __( 'Internship', 'performant-careers' ),
			'VOLUNTEER'  => __( 'Volunteer', 'performant-careers' ),
			'PER_DIEM'   => __( 'Per diem', 'performant-careers' ),
			'OTHER'      => __( 'Other', 'performant-careers' ),
		);
	}

	/**
	 * Salary periods in words.
	 *
	 * @return array<string,string>
	 */
	private static function salary_units(): array {
		return array(
			'HOUR'  => __( 'per hour', 'performant-careers' ),
			'DAY'   => __( 'per day', 'performant-careers' ),
			'WEEK'  => __( 'per week', 'performant-careers' ),
			'MONTH' => __( 'per month', 'performant-careers' ),
			'YEAR'  => __( 'per year', 'performant-careers' ),
		);
	}
}
