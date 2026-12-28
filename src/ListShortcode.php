<?php
/**
 * The [perfcareers_jobs] shortcode: the Job list for classic editors and page builders (SPEC §8 F8, F9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

/**
 * Registers the shortcode and hands its attributes to ListBlock's renderer. No markup of its own, so there is one copy
 * of the list to keep right.
 */
final class ListShortcode {

	const TAG = 'perfcareers_jobs';

	/**
	 * Hook into WordPress.
	 */
	public function hook(): void {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the shortcode. Enqueues nothing and runs no query until it is used.
	 */
	public function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The shortcode callback.
	 *
	 * @param array<string,string>|string $atts Attributes as typed: type="...", category="..." and empty="...".
	 * @return string Escaped HTML.
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'type'     => '',
				'category' => '',
				'empty'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);
		return ListBlock::render_list(
			array(
				'employmentType' => $atts['type'],
				'category'       => $atts['category'],
				'emptyText'      => $atts['empty'],
			),
			time()
		);
	}
}
