<?php
/**
 * The single job page: details, apply link, closed state, theme override (SPEC §8 F3, F5, §9 Templates).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\Fields;
use Performant\Careers\Templates;
use WP_UnitTestCase;

/**
 * Closed-state tests pass a frozen $now; none reads the clock for a boundary.
 */
class TemplatesTest extends WP_UnitTestCase {

	/**
	 * Theme active before a test switched it.
	 *
	 * @var string
	 */
	private string $theme = '';

	public function set_up(): void {
		parent::set_up();
		$this->theme = get_stylesheet();
	}

	public function tear_down(): void {
		// Undo register_theme_directory(); core has no unregister.
		$GLOBALS['wp_theme_directories'] = array_values( array_diff( $GLOBALS['wp_theme_directories'], array( __DIR__ . '/fixtures/themes' ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		if ( get_stylesheet() !== $this->theme ) {
			switch_theme( $this->theme );
		}
		parent::tear_down();
	}

	/**
	 * A published job with the given meta.
	 *
	 * @param array<string,string> $meta Job meta.
	 */
	private function job( array $meta ): \WP_Post {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'perfcareers_job',
				'post_status'  => 'publish',
				'post_title'   => 'Gardener',
				'post_content' => 'Tend the beds.',
				'meta_input'   => $meta,
			)
		);
		return get_post( $id );
	}

	/**
	 * Visit a job's page and step into the loop, as a theme does, then filter its content.
	 *
	 * @param \WP_Post $post The job.
	 */
	private function rendered_content( \WP_Post $post ): string {
		// The query var, not the pretty permalink: a multisite test install has no rewrite rules for the type.
		$this->go_to( add_query_arg( 'perfcareers_job', $post->post_name, home_url( '/' ) ) );
		the_post();
		return (string) apply_filters( 'the_content', 'Tend the beds.' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The core filter under test.
	}

	public function test_url_apply_link_has_noopener(): void {
		$html = Templates::details( $this->job( array( Fields::APPLY => 'https://example.com/apply?a=1&b=2' ) ), 0 );

		$this->assertStringContainsString( '<a class="perfcareers-apply" href="https://example.com/apply?a=1&#038;b=2" rel="noopener">Apply</a>', $html );
	}

	public function test_mailto_link_shows_the_address(): void {
		$html = Templates::details( $this->job( array( Fields::APPLY => 'mailto:jobs@example.com' ) ), 0 );

		$this->assertStringContainsString( 'class="perfcareers-apply" href="mailto:jobs@example.com"', $html );
		$this->assertStringContainsString( 'or email jobs@example.com', $html );
	}

	public function test_closed_job_shows_closed_and_no_apply_link(): void {
		$post = $this->job(
			array(
				Fields::APPLY    => 'https://example.com/apply',
				Fields::END_DATE => '2026-01-10',
			)
		);

		$after_close = ( new \DateTimeImmutable( '2026-01-11 00:00:00', wp_timezone() ) )->getTimestamp();

		$html = Templates::details( $post, $after_close );

		$this->assertStringContainsString( 'This position is closed', $html );
		$this->assertStringNotContainsString( 'perfcareers-apply', $html );
		$this->assertStringNotContainsString( 'Apply by', $html );
	}

	public function test_open_job_on_its_last_day_shows_apply_by_and_the_link(): void {
		$post = $this->job(
			array(
				Fields::APPLY    => 'https://example.com/apply',
				Fields::END_DATE => '2026-01-10',
			)
		);

		$last_second = ( new \DateTimeImmutable( '2026-01-10 23:59:59', wp_timezone() ) )->getTimestamp();

		$html = Templates::details( $post, $last_second );

		$this->assertStringContainsString( 'perfcareers-apply', $html );
		$this->assertStringContainsString( 'Apply by', $html );
		$this->assertStringNotContainsString( 'This position is closed', $html );
	}

	public function test_details_show_the_fields_in_words(): void {
		$html = Templates::details(
			$this->job(
				array(
					Fields::ORGANISATION    => 'Acme <b>Ltd</b>',
					Fields::REMOTE          => '1',
					Fields::EMPLOYMENT_TYPE => 'PART_TIME',
					Fields::SALARY_MIN      => '30000',
					Fields::SALARY_MAX      => '40000',
					Fields::SALARY_CURRENCY => 'GBP',
					Fields::SALARY_UNIT     => 'YEAR',
				)
			),
			0
		);

		$this->assertStringContainsString( 'class="perfcareers-job__meta"', $html );
		$this->assertStringContainsString( 'Acme Ltd', $html );
		$this->assertStringContainsString( 'Remote', $html );
		$this->assertStringContainsString( 'Part time', $html );
		$this->assertStringContainsString( 'GBP 30,000–40,000 per year', $html );
		$this->assertStringNotContainsString( 'perfcareers-apply', $html, 'No link without an apply link.' );
	}

	public function test_location_is_joined_from_its_parts(): void {
		$html = Templates::details(
			$this->job(
				array(
					Fields::LOCATION => 'Leeds',
					Fields::REGION   => 'West Yorkshire',
					Fields::COUNTRY  => 'GB',
				)
			),
			0
		);

		$this->assertStringContainsString( 'Leeds, West Yorkshire, GB', $html );
	}

	public function test_the_content_gets_the_details_on_a_job_page(): void {
		$content = $this->rendered_content( $this->job( array( Fields::APPLY => 'https://example.com/apply' ) ) );

		$this->assertStringContainsString( 'Tend the beds.', $content );
		$this->assertSame( 1, substr_count( $content, 'class="perfcareers-job"' ) );
	}

	public function test_the_content_is_unchanged_outside_a_job_page(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
		the_post();

		$this->assertStringNotContainsString( 'perfcareers-job', (string) apply_filters( 'the_content', 'Hello.' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The core filter under test.
	}

	public function test_theme_file_overrides_and_content_is_unchanged(): void {
		register_theme_directory( __DIR__ . '/fixtures/themes' );
		wp_clean_themes_cache();
		switch_theme( 'perfcareers-override' );
		$post = $this->job( array( Fields::APPLY => 'https://example.com/apply' ) );

		$content  = $this->rendered_content( $post );
		$template = apply_filters( 'template_include', get_single_template() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The core filter under test.

		$this->assertSame( __DIR__ . '/fixtures/themes/perfcareers-override/single-perfcareers_job.php', $template );
		$this->assertStringNotContainsString( 'perfcareers-job', $content );
		$this->assertTrue( Templates::theme_overrides() );
	}
}
