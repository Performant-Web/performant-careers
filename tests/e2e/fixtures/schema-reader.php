<?php
/**
 * Test-only stand-in for a schema plugin that prints its own JobPosting (SPEC §8 F6, §15 q3).
 * tests/ never ships (.distignore).
 *
 * tests/e2e/org/conflict.spec.ts copies this file into the tests site's wp-content/mu-plugins and
 * removes it afterwards. Like any schema plugin following the F6 contract, it prints a JobPosting for
 * `perfcareers_job` only when `apply_filters( 'perfcareers_owns_jobposting', true )` is false. While the
 * option `perfcareers_test_disown` is set, it also makes that filter return false, as the real plugin would.
 *
 * @package Performant\Careers
 */

add_filter(
	'perfcareers_owns_jobposting',
	static function ( $owns ) {
		return get_option( 'perfcareers_test_disown' ) ? false : $owns;
	},
	20
);

add_action(
	'wp_head',
	static function () {
		if ( ! is_singular( 'perfcareers_job' ) || apply_filters( 'perfcareers_owns_jobposting', true ) ) {
			return;
		}
		$data = array(
			'@context' => 'https://schema.org',
			'@type'    => 'JobPosting',
			'title'    => 'Printed by the schema reader',
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG ) . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
);
