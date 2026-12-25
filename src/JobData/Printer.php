<?php
/**
 * Prints the one JobPosting block on an open job page, and lets other plugins see that Careers owns job data (SPEC §8 F4, F6, §9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\JobData;

use Performant\Careers\Expiry;
use Performant\Careers\PostType;
use WP_Post;

/**
 * Prints nothing unless the job is open and complete. Builder makes the data; Expiry decides open or closed.
 */
final class Printer {

	/**
	 * Flags for wp_json_encode: the block must not end early on "</script>" (SPEC §13), so < > & are escaped.
	 */
	const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

	/**
	 * Hook into WordPress.
	 */
	public function hook(): void {
		add_action( 'wp_head', array( $this, 'print_block' ) );
	}

	/**
	 * The wp_head callback: returns at once unless this is a job page, so other pages do no work (SPEC §10).
	 */
	public function print_block(): void {
		if ( ! is_singular( PostType::TYPE ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		// Escaped by wp_json_encode with JSON_HEX_TAG, so the block cannot close its own script tag.
		echo self::block( $post, time() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * The script block for a job, or '' when another plugin owns the data, the job is not open, or Builder finds a missing field.
	 *
	 * @param WP_Post $post The job.
	 * @param int     $now  Unix time; tests pass a frozen value.
	 */
	public static function block( WP_Post $post, int $now ): string {
		// Other plugins that print JobPosting for our type return false here and leave it to us, or the reverse (F6).
		if ( ! (bool) apply_filters( 'perfcareers_owns_jobposting', true, $post ) || ! Expiry::is_open( $post, $now ) ) {
			return '';
		}
		$data = Builder::build( $post );
		if ( null === $data ) {
			return '';
		}
		/**
		 * Filters the JobPosting array before it is printed. Return an array; anything else prints nothing.
		 *
		 * @param array<string,mixed> $data The JobPosting data.
		 * @param WP_Post             $post The job.
		 */
		/**
		 * The filter's result, of any type: only an array prints.
		 *
		 * @var mixed $filtered
		 */
		$filtered = apply_filters( 'perfcareers_jobposting', $data, $post );
		if ( ! is_array( $filtered ) ) {
			return '';
		}
		$json = wp_json_encode( $filtered, self::JSON_FLAGS );
		if ( false === $json ) {
			return '';
		}
		return '<script type="application/ld+json">' . $json . '</script>';
	}
}
