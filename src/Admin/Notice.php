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
	 * The text for each missing field, in the order given.
	 *
	 * @param string[] $missing Field names from Builder::missing().
	 * @return string[]
	 */
	public static function messages( array $missing ): array {
		return array_map( array( self::class, 'message_for' ), $missing );
	}

	/**
	 * One whole sentence per field. Each is a literal string so translators see it complete;
	 * a sentence with the key spliced in would not translate and could leak a raw key.
	 *
	 * @param string $field A key from Builder::missing().
	 */
	private static function message_for( string $field ): string {
		return match ( $field ) {
			'title'        => __( 'Job data not printed: add a title', 'performant-careers' ),
			'description'  => __( 'Job data not printed: add a description', 'performant-careers' ),
			'organisation' => __( 'Job data not printed: add the organisation', 'performant-careers' ),
			// Either an address or the remote flag fixes it, so the sentence names both.
			'location'     => __( 'Job data not printed: add a location or mark remote', 'performant-careers' ),
			'country'      => __( 'Job data not printed: add the country (two letters, such as GB)', 'performant-careers' ),
			default        => __( 'Job data not printed: a required field is empty', 'performant-careers' ),
		};
	}
}
