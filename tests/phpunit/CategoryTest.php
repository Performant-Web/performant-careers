<?php
/**
 * The job category taxonomy (SPEC §8 F9, §12 F9 row).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\Tests;

use Performant\Careers\PostType;
use WP_UnitTestCase;

/**
 * Covers registration, the absence of a public archive and who may do what.
 */
class CategoryTest extends WP_UnitTestCase {

	public function test_taxonomy_is_registered_for_jobs_only(): void {
		$this->assertTrue( taxonomy_exists( PostType::CATEGORY ) );
		$this->assertSame( 'perfcareers_category', PostType::CATEGORY );
		$taxonomy = get_taxonomy( PostType::CATEGORY );
		$this->assertSame( array( PostType::TYPE ), $taxonomy->object_type );
		$this->assertTrue( $taxonomy->hierarchical );
		$this->assertTrue( $taxonomy->show_in_rest );
		$this->assertTrue( $taxonomy->show_ui );
		$this->assertTrue( $taxonomy->show_admin_column );
		$this->assertFalse( $taxonomy->show_in_nav_menus );
		$this->assertFalse( $taxonomy->show_tagcloud );
		$this->assertSame( 'Categories', $taxonomy->labels->name );
		$this->assertSame( 'Category', $taxonomy->labels->singular_name );
	}

	public function test_taxonomy_has_no_public_archive(): void {
		global $wp_rewrite;
		$taxonomy = get_taxonomy( PostType::CATEGORY );
		$this->assertFalse( $taxonomy->public );
		$this->assertFalse( $taxonomy->publicly_queryable );
		$this->assertFalse( $taxonomy->rewrite );
		$this->assertFalse( $taxonomy->query_var );
		$this->assertArrayNotHasKey( PostType::CATEGORY, $wp_rewrite->extra_permastructs );
	}

	public function test_editor_assigns_and_author_cannot_create(): void {
		$term = self::factory()->term->create( array( 'taxonomy' => PostType::CATEGORY ) );
		$caps = get_taxonomy( PostType::CATEGORY )->cap;
		$this->assertSame( 'manage_categories', $caps->edit_terms );
		$this->assertSame( 'edit_posts', $caps->assign_terms );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertTrue( current_user_can( 'assign_term', $term ) );
		$this->assertTrue( current_user_can( $caps->edit_terms ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->assertTrue( current_user_can( 'assign_term', $term ) );
		$this->assertFalse( current_user_can( $caps->edit_terms ) );
		$this->assertFalse( current_user_can( 'edit_term', $term ) );
	}
}
