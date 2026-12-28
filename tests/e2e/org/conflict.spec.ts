import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { clearDebugLog, readDebugLog, testsCli, wpCli } from '../utils/debug-log';

// Conflict set (QUALITY §6, SPEC §11, §12 F6): an SEO plugin alongside ours still leaves exactly one
// JobPosting on an open job and none on a closed one, with a clean debug.log. Yoast SEO is the one
// whose schema graph can collide with ours. A second case checks the F6 contract with a stand-in
// schema plugin (tests/e2e/fixtures/schema-reader.php).
const READER = 'wp-content/mu-plugins/perfcareers-schema-reader.php';

/** How many JobPosting types the page's ld+json blocks hold, inside any @graph too. */
async function jobPostings( page: Page ): Promise< { blocks: number; jobPostings: number } > {
	const blocks = await page.locator( 'script[type="application/ld+json"]' ).allTextContents();
	const jobPostings = blocks.reduce( ( total, text ) => total + ( text.match( /"@type"\s*:\s*"JobPosting"/g ) ?? [] ).length, 0 );
	return { blocks: blocks.length, jobPostings };
}

/** The text of all the page's ld+json blocks. */
async function ldJson( page: Page ): Promise< string > {
	return ( await page.locator( 'script[type="application/ld+json"]' ).allTextContents() ).join( '\n' );
}

/** Create a published job through WP-CLI and return its URL. A closed one ended two days ago. */
function createJob( closed: boolean ): string {
	const end = closed ? '-2 days' : '+30 days';
	const id = wpCli(
		`eval '$id = wp_insert_post( array( "post_type" => "perfcareers_job", "post_status" => "publish", "post_title" => "Conflict gardener", "post_content" => "Look after the garden.", "meta_input" => array( "perfcareers_organisation" => "Acme", "perfcareers_location" => "Leeds", "perfcareers_apply" => "https://example.com/apply", "perfcareers_end_date" => gmdate( "Y-m-d", strtotime( "${ end }" ) ) ) ) ); echo $id;'`
	).trim();
	expect( id ).toMatch( /^\d+$/ );
	return `/?p=${ id }`;
}

test.describe( 'Conflict set: schema', () => {
	const urls: Record< string, string > = {};

	test.beforeAll( () => {
		urls.open = createJob( false );
		urls.closed = createJob( true );
		clearDebugLog();
	} );

	test.afterAll( () => {
		wpCli( 'plugin deactivate wordpress-seo' );
		wpCli( 'plugin delete wordpress-seo' );
		testsCli( `rm -f ${ READER }` );
		wpCli( 'option delete perfcareers_test_disown' );
		wpCli( `eval 'foreach ( get_posts( array( "post_type" => "perfcareers_job", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $id ) { wp_delete_post( $id, true ); }'` );
	} );

	test( 'with Yoast SEO active an open job has one JobPosting and a closed one none', async ( { page } ) => {
		test.setTimeout( 300_000 );
		// CI has internet; a sandbox without it installs the plugin before the run.
		if ( ! wpCli( 'plugin is-installed wordpress-seo && echo yes' ).includes( 'yes' ) ) {
			expect( wpCli( 'plugin install wordpress-seo' ) ).toContain( 'Success' );
		}
		expect( wpCli( 'plugin activate wordpress-seo' ) ).toContain( 'Success' );
		console.log( `wordpress-seo ${ wpCli( 'plugin get wordpress-seo --field=version' ).trim() }` );

		await page.goto( urls.open );
		const open = await jobPostings( page );
		expect( open.jobPostings, 'JobPosting types on an open job (F6)' ).toBe( 1 );

		await page.goto( urls.closed );
		expect( ( await jobPostings( page ) ).jobPostings, 'JobPosting types on a closed job (F4)' ).toBe( 0 );

		const lines = readDebugLog()
			.split( '\n' )
			.filter( ( line ) => /PHP (Notice|Warning|Fatal error|Deprecated)/.test( line ) )
			// Core's own update check warns where the site has no internet; that is not either plugin's.
			.filter( ( line ) => /PHP Fatal error|plugins\/(performant-careers|wordpress-seo)\//.test( line ) );
		expect( lines, 'debug.log lines from either plugin' ).toEqual( [] );
	} );

	test( 'a schema plugin that owns the data leaves one JobPosting, its own', async ( { page } ) => {
		wpCli( 'plugin deactivate wordpress-seo' );
		testsCli( `mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-careers/tests/e2e/fixtures/schema-reader.php ${ READER }` );

		await page.goto( urls.open );
		expect( ( await jobPostings( page ) ).jobPostings, 'default filter: ours only' ).toBe( 1 );
		expect( await ldJson( page ) ).toContain( 'Conflict gardener' );

		wpCli( 'option update perfcareers_test_disown 1' );
		await page.goto( urls.open );
		expect( ( await jobPostings( page ) ).jobPostings, 'filter false: the reader’s only' ).toBe( 1 );
		const text = await ldJson( page );
		expect( text ).toContain( 'Printed by the schema reader' );
		expect( text ).not.toContain( 'Conflict gardener' );
	} );
} );
