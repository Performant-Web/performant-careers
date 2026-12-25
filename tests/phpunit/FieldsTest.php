<?php
/**
 * Job field sanitising and validating (SPEC §9 Fields, §12 F1).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use WP_UnitTestCase;

/**
 * Covers Fields: every job field is cleaned or rejected before it reaches post meta.
 */
class FieldsTest extends WP_UnitTestCase {

	public function test_keys_are_the_prefixed_job_fields() {
		$keys = Fields::keys();
		$this->assertContains( 'perfcareers_apply', $keys );
		$this->assertContains( 'perfcareers_salary_max', $keys );
		foreach ( $keys as $key ) {
			$this->assertStringStartsWith( 'perfcareers_', $key );
		}
	}

	public function test_apply_link_accepts_http_https_and_mailto() {
		$this->assertSame( 'https://example.com/jobs/1', Fields::apply_link( 'https://example.com/jobs/1' ) );
		$this->assertSame( 'http://example.com', Fields::apply_link( 'http://example.com' ) );
		$this->assertSame( 'mailto:jobs@example.com', Fields::apply_link( 'mailto:jobs@example.com' ) );
	}

	public function test_apply_link_scheme_is_case_insensitive() {
		$this->assertSame( 'https://example.com/', Fields::apply_link( 'HTTPS://example.com/' ) );
	}

	public function test_apply_link_trims_and_encodes_spaces() {
		$this->assertSame( 'https://example.com/a%20b', Fields::apply_link( '  https://example.com/a b  ' ) );
	}

	/**
	 * Every link outside the scheme list is a WP_Error.
	 *
	 * @dataProvider rejected_links
	 *
	 * @param string $link Submitted link.
	 */
	public function test_apply_link_rejects_everything_else( $link ) {
		$this->assertWPError( Fields::apply_link( $link ) );
	}

	/**
	 * Links that must never be stored.
	 *
	 * @return array<string, array{string}>
	 */
	public function rejected_links() {
		return array(
			'javascript'         => array( 'javascript:alert(1)' ),
			'data'               => array( 'data:text/html,x' ),
			'ftp'                => array( 'ftp://x' ),
			'empty'              => array( '' ),
			'whitespace only'    => array( "   \t " ),
			'bare word'          => array( 'jobs' ),
			'bare domain'        => array( 'example.com/jobs' ),
			'https without host' => array( 'https://' ),
			'mailto not email'   => array( 'mailto:not-an-email' ),
			'mailto empty'       => array( 'mailto:' ),
			'not a string'       => array( array( 'https://example.com' ) ),
		);
	}

	public function test_apply_link_error_has_a_code_and_plain_message() {
		$error = Fields::apply_link( 'javascript:alert(1)' );
		$this->assertSame( 'perfcareers_invalid_apply_link', $error->get_error_code() );
		$this->assertSame( 'The apply link must start with https://, http:// or mailto:.', $error->get_error_message() );
	}

	public function test_end_date_accepts_a_real_calendar_date() {
		$this->assertSame( '2027-01-30', Fields::end_date( '2027-01-30' ) );
		$this->assertSame( '', Fields::end_date( '' ) );
	}

	/**
	 * Impossible dates and other formats are a WP_Error.
	 *
	 * @dataProvider rejected_dates
	 *
	 * @param string $date Submitted date.
	 */
	public function test_end_date_rejects_impossible_or_other_formats( $date ) {
		$this->assertWPError( Fields::end_date( $date ) );
	}

	/**
	 * Dates that are not a real Y-m-d day.
	 *
	 * @return array<string, array{string}>
	 */
	public function rejected_dates() {
		return array(
			'no such day' => array( '2027-02-30' ),
			'day first'   => array( '30/01/2027' ),
			'with time'   => array( '2027-01-30 10:00' ),
		);
	}

	public function test_country_is_upper_cased_and_must_be_two_letters() {
		$this->assertSame( 'GB', Fields::country( 'gb' ) );
		$this->assertSame( '', Fields::country( '' ) );
		$this->assertWPError( Fields::country( 'GBR' ) );
		$this->assertWPError( Fields::country( 'G1' ) );
	}

	public function test_employment_type_must_be_a_known_value() {
		$this->assertSame( 'PART_TIME', Fields::employment_type( 'part_time' ) );
		$this->assertSame( '', Fields::employment_type( '' ) );
		$this->assertWPError( Fields::employment_type( 'SOMETIMES' ) );
	}

	public function test_currency_is_upper_cased_and_must_be_three_letters() {
		$this->assertSame( 'EUR', Fields::currency( 'eur' ) );
		$this->assertSame( '', Fields::currency( '' ) );
		$this->assertWPError( Fields::currency( 'EURO' ) );
		$this->assertWPError( Fields::currency( 'US' ) );
	}

	public function test_salary_unit_must_be_a_known_value() {
		$this->assertSame( 'HOUR', Fields::salary_unit( 'hour' ) );
		$this->assertSame( '', Fields::salary_unit( '' ) );
		$this->assertWPError( Fields::salary_unit( 'FORTNIGHT' ) );
	}

	public function test_salary_amount_is_a_non_negative_number() {
		$this->assertSame( '45000', Fields::salary_amount( '45000' ) );
		$this->assertSame( '45.5', Fields::salary_amount( ' 45.5 ' ) );
		$this->assertSame( '0', Fields::salary_amount( '0' ) );
		$this->assertSame( '', Fields::salary_amount( '' ) );
		$this->assertWPError( Fields::salary_amount( '-1' ) );
		$this->assertWPError( Fields::salary_amount( '1,200' ) );
		$this->assertWPError( Fields::salary_amount( 'lots' ) );
	}

	public function test_salary_max_below_min_is_an_error() {
		$this->assertTrue( Fields::salary_range( '30000', '45000' ) );
		$this->assertTrue( Fields::salary_range( '30000', '30000' ) );
		$this->assertTrue( Fields::salary_range( '', '45000' ) );
		$this->assertTrue( Fields::salary_range( '30000', '' ) );
		$this->assertWPError( Fields::salary_range( '45000', '30000' ) );
	}

	public function test_remote_flag_is_stored_as_one_or_empty() {
		$this->assertSame( '1', Fields::sanitise( 'perfcareers_remote', '1' ) );
		$this->assertSame( '1', Fields::sanitise( 'perfcareers_remote', 'on' ) );
		$this->assertSame( '', Fields::sanitise( 'perfcareers_remote', '' ) );
	}

	public function test_text_fields_strip_tags_and_trim() {
		$this->assertSame( 'Acme Ltd', Fields::sanitise( 'perfcareers_organisation', ' Acme <b>Ltd</b> ' ) );
		$this->assertSame( 'Leeds', Fields::sanitise( 'perfcareers_location', ' Leeds ' ) );
	}

	public function test_sanitise_routes_each_key_to_its_rule() {
		$this->assertSame( 'https://example.com', Fields::sanitise( 'perfcareers_apply', 'https://example.com' ) );
		$this->assertSame( '2027-01-30', Fields::sanitise( 'perfcareers_end_date', '2027-01-30' ) );
		$this->assertWPError( Fields::sanitise( 'perfcareers_apply', 'javascript:alert(1)' ) );
	}

	public function test_sanitise_rejects_an_unknown_key() {
		$this->assertWPError( Fields::sanitise( 'perfcareers_nope', 'x' ) );
	}
}
