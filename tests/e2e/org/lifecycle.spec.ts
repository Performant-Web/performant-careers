import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, ourLogLines, readDebugLog, testsCli, wpCli } from '../utils/debug-log';
import { mainFlow, setPluginStatus } from '../utils/main-flow';

// Org pain suite, lifecycle (QUALITY §3 and §3.1, SPEC §14): activate → the main flow → deactivate →
// uninstall, with nothing of ours in debug.log and, after uninstall, nothing with our prefix left
// (tests/e2e/fixtures/leftovers.php). Uninstall runs uninstall.php through WP-CLI with --skip-delete:
// the plugin's folder is this checkout, which deleting would remove. A second run ticks
// "Keep data" (option perfcareers_keep_data) and expects the jobs to remain.
function leftovers(): string[] {
	return JSON.parse( testsCli( 'wp eval-file wp-content/plugins/performant-careers/tests/e2e/fixtures/leftovers.php' ) );
}

test.describe( 'Org pain suite: lifecycle', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.afterAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		await requestUtils.deleteAllPages();
	} );

	test( 'activate, use, deactivate and uninstall leaves nothing behind', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		await setPluginStatus( requestUtils, 'inactive' );
		expect( wpCli( 'plugin uninstall performant-careers --skip-delete' ) ).toContain( 'Success' );

		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );
		expect( leftovers(), 'nothing with our prefix after uninstall (QUALITY §3.1)' ).toEqual( [] );
	} );

	test( 'uninstall with Keep data leaves the jobs and removes the events', async ( { browser, page, admin, editor, requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		clearDebugLog();
		await mainFlow( { browser, page, admin, editor, requestUtils } );

		wpCli( `eval '$id = wp_insert_post( array( "post_type" => "perfcareers_job", "post_status" => "publish", "post_title" => "Kept job", "meta_input" => array( "perfcareers_location" => "Leeds" ) ) ); wp_schedule_single_event( time() + 3600, "perfcareers_expire", array( $id ) );'` );
		await setPluginStatus( requestUtils, 'inactive' );
		wpCli( 'option update perfcareers_keep_data 1' );
		expect( wpCli( 'plugin uninstall performant-careers --skip-delete' ) ).toContain( 'Success' );

		const left = leftovers();
		expect( left.some( ( item ) => item.startsWith( 'post:perfcareers_job#' ) ), 'the jobs remain' ).toBe( true );
		expect( left.filter( ( item ) => item.startsWith( 'cron:' ) ), 'no events remain' ).toEqual( [] );
		expect( ourLogLines( readDebugLog() ), 'debug.log lines from our files' ).toEqual( [] );

		// Tidy up so later specs start clean.
		wpCli( 'option delete perfcareers_keep_data' );
		wpCli( `eval 'foreach ( get_posts( array( "post_type" => "perfcareers_job", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $id ) { wp_delete_post( $id, true ); }'` );
	} );
} );
