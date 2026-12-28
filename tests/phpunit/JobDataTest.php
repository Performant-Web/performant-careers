<?php
/**
 * JobPosting data and the required-fields test (SPEC §8 F4, §12).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\JobData\Builder;
use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Builder cases.
 */
class JobDataTest extends WP_UnitTestCase {

	/**
	 * Creates the fixture job with overrides; a null override removes that field.
	 *
	 * @param array<string,mixed> $meta Meta overrides.
	 * @param array<string,mixed> $post Post overrides.
	 */
	private function job( array $meta = array(), array $post = array() ): \WP_Post {
		$fixture = require __DIR__ . '/fixtures/jobs.php';
		$meta    = array_filter( array_merge( $fixture['meta'], $meta ), static fn( $v ) => null !== $v );
		$id      = self::factory()->post->create( array_merge( $fixture['post'], $post, array( 'meta_input' => $meta ) ) );
		return get_post( $id );
	}

	public function test_complete_job_gives_every_required_property(): void {
		$data = Builder::build( $this->job() );
		$this->assertSame( 'JobPosting', $data['@type'] );
		$this->assertSame( 'https://schema.org', $data['@context'] );
		$this->assertSame( 'Warehouse Lead', $data['title'] );
		$this->assertStringContainsString( '<strong>night</strong>', $data['description'] );
		$this->assertMatchesRegularExpression( '/^2026-03-01T09:00:00[+-]\d{2}:\d{2}$/', $data['datePosted'] );
		$this->assertSame( 'Acme Ltd', $data['hiringOrganization']['name'] );
		$this->assertSame( 'Leeds', $data['jobLocation']['address']['addressLocality'] );
		$this->assertSame( 'GB', $data['jobLocation']['address']['addressCountry'] );
		$this->assertArrayNotHasKey( 'jobLocationType', $data );
	}

	/**
	 * One case per required field.
	 *
	 * @return array<string,array{0:string,1:array<string,mixed>,2:array<string,mixed>}>
	 */
	public function missing_fields(): array {
		return array(
			'title'        => array( 'title', array(), array( 'post_title' => '' ) ),
			'description'  => array( 'description', array(), array( 'post_content' => '' ) ),
			'organisation' => array( 'organisation', array( Fields::ORGANISATION => null ), array() ),
			'location'     => array( 'location', array( Fields::LOCATION => null ), array() ),
			'country'      => array(
				'country',
				array(
					Fields::REMOTE   => '1',
					Fields::LOCATION => null,
					Fields::COUNTRY  => null,
				),
				array(),
			),
		);
	}

	/**
	 * Each missing field stops the data and is named.
	 *
	 * @dataProvider missing_fields
	 *
	 * @param string              $field Expected key.
	 * @param array<string,mixed> $meta  Meta overrides.
	 * @param array<string,mixed> $post  Post overrides.
	 */
	public function test_missing_field_gives_nothing( string $field, array $meta, array $post ): void {
		$job = $this->job( $meta, $post );
		$this->assertNull( Builder::build( $job ) );
		$this->assertSame( array( $field ), Builder::missing( $job ) );
	}

	public function test_remote_job_has_telecommute_and_no_location(): void {
		$job  = $this->job(
			array(
				Fields::REMOTE   => '1',
				Fields::LOCATION => null,
			)
		);
		$data = Builder::build( $job );
		$this->assertSame( 'TELECOMMUTE', $data['jobLocationType'] );
		$this->assertSame( 'GB', $data['applicantLocationRequirements']['name'] );
		$this->assertArrayNotHasKey( 'jobLocation', $data );
	}

	public function test_on_site_job_without_country_is_complete_and_has_no_country_key(): void {
		$job  = $this->job( array( Fields::COUNTRY => null ) );
		$data = Builder::build( $job );
		$this->assertSame( array(), Builder::missing( $job ) );
		$this->assertArrayNotHasKey( 'addressCountry', $data['jobLocation']['address'] );
	}

	public function test_one_salary_amount_has_value_only_and_no_direct_apply_or_identifier(): void {
		$data = Builder::build(
			$this->job(
				array(
					Fields::SALARY_MIN      => '30000',
					Fields::SALARY_CURRENCY => 'GBP',
					Fields::SALARY_UNIT     => 'YEAR',
				)
			)
		);
		$this->assertSame( 30000.0, $data['baseSalary']['value']['value'] );
		$this->assertArrayNotHasKey( 'minValue', $data['baseSalary']['value'] );
		$this->assertArrayNotHasKey( 'maxValue', $data['baseSalary']['value'] );
		$this->assertArrayNotHasKey( 'directApply', $data );
		$this->assertArrayNotHasKey( 'identifier', $data );
	}

	public function test_salary_range_uses_its_unit(): void {
		$data = Builder::build(
			$this->job(
				array(
					Fields::SALARY_MIN      => '15',
					Fields::SALARY_MAX      => '18.5',
					Fields::SALARY_CURRENCY => 'GBP',
					Fields::SALARY_UNIT     => 'HOUR',
				)
			)
		);
		$this->assertSame( 'HOUR', $data['baseSalary']['value']['unitText'] );
		$this->assertSame( 'GBP', $data['baseSalary']['currency'] );
		$this->assertSame( 18.5, $data['baseSalary']['value']['maxValue'] );
		$this->assertSame( 15.0, $data['baseSalary']['value']['minValue'] );
		$this->assertArrayNotHasKey( 'value', $data['baseSalary']['value'] );
	}

	public function test_no_salary_and_no_end_date_print_neither(): void {
		$data = Builder::build( $this->job() );
		$this->assertArrayNotHasKey( 'baseSalary', $data );
		$this->assertArrayNotHasKey( 'validThrough', $data );
	}

	public function test_end_date_gives_valid_through(): void {
		$data = Builder::build( $this->job( array( Fields::END_DATE => '2099-01-31' ) ) );
		$this->assertStringStartsWith( '2099-02-01T00:00:00', $data['validThrough'] );
	}

	public function test_very_long_description_builds(): void {
		$data = Builder::build( $this->job( array(), array( 'post_content' => str_repeat( 'word ', 4000 ) ) ) );
		$this->assertGreaterThan( 19999, strlen( $data['description'] ) );
	}

	public function test_category_does_not_change_the_job_data(): void {
		$job    = $this->job();
		$before = Builder::build( $job );
		$term   = self::factory()->term->create( array( 'taxonomy' => PostType::CATEGORY ) );
		$this->assertIsArray( wp_set_object_terms( $job->ID, array( $term ), PostType::CATEGORY ) );
		$this->assertSame( array( $term ), wp_get_object_terms( $job->ID, PostType::CATEGORY, array( 'fields' => 'ids' ) ) );
		$after = Builder::build( get_post( $job->ID ) );
		$this->assertSame( $before, $after );
		$this->assertArrayNotHasKey( 'category', $after );
		$this->assertArrayNotHasKey( 'occupationalCategory', $after );
	}
}
