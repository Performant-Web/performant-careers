<?php
/**
 * The editor's message when a job prints no job data (SPEC §9 Admin\Notice, F1).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Admin;

use Performant\Careers\JobData\Builder;
use WP_Post;

/**
 * Shown inside the "Job details" meta box, so it appears in both editors and nowhere else.
 */
final class Notice {

	/**
	 * Print one warning line per missing field. Nothing for a complete job or a new, unsaved one.
	 *
	 * @param WP_Post $post The job.
	 */
	public static function render( WP_Post $post ): void {
		// An Add New screen is empty by design; listing every gap there is noise, not help.
		if ( 'auto-draft' === $post->post_status ) {
			return;
		}
		foreach ( self::messages( Builder::missing( $post ) ) as $message ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html( $message ) . '</p></div>';
		}
	}

	/**
	 * The text for each missing field, in the order given. Location has its own wording because
	 * the fix is either an address or the remote flag.
	 *
	 * @param string[] $missing Field names from Builder::missing().
	 * @return string[]
	 */
	public static function messages( array $missing ): array {
		$messages = array();
		foreach ( $missing as $field ) {
			$messages[] = 'location' === $field
				? __( 'Job data not printed: add a location or mark remote', 'performant-careers' )
				/* translators: %s: the name of a missing job field, such as organisation. */
				: sprintf( __( 'Job data not printed: add %s', 'performant-careers' ), $field );
		}
		return $messages;
	}
}
