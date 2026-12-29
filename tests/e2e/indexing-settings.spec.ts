import { generateKeyPairSync } from 'node:crypto';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';

// F10 settings screen, main flow (SPEC §8 F10, §12): off on a fresh site; a saved key is never shown;
// a failed ping is shown on the job. No real request: the 403 is stored on the job's meta, and the
// outbound logger stays on to prove nothing reached Google.
test.describe( 'Tell Google settings (F10)', () => {
	let jobId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		wpCli( 'option delete perfcareers_indexing_enabled' );
		wpCli( 'option delete perfcareers_indexing_key' );
		const job = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/perfcareers_job',
			data: { title: `Indexing ${ Date.now() }`, status: 'publish' },
		} );
		jobId = ( job as { id: number } ).id;
		outboundLogger( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		outboundLogger( 'off' );
		wpCli( 'option delete perfcareers_indexing_enabled' );
		wpCli( 'option delete perfcareers_indexing_key' );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/perfcareers_job/${ jobId }`, params: { force: true } } );
	} );

	test( 'off on a fresh site, a saved key is hidden, a failed ping is shown', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', 'post_type=perfcareers_job&page=perfcareers-settings' );
		await expect( page.getByLabel( 'Tell Google when a job is published, changed or closed' ) ).not.toBeChecked();

		const { privateKey } = generateKeyPairSync( 'rsa', {
			modulusLength: 2048,
			privateKeyEncoding: { type: 'pkcs8', format: 'pem' },
			publicKeyEncoding: { type: 'spki', format: 'pem' },
		} );
		const body = privateKey.replace( /-----[A-Z ]+-----|\s+/g, '' );
		const json = JSON.stringify( { type: 'service_account', client_email: 'bot@example.iam.gserviceaccount.com', private_key: privateKey } );

		await page.getByLabel( 'Google service-account key (JSON)' ).fill( json );
		await page.getByLabel( 'Tell Google when a job is published, changed or closed' ).check();
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();

		await expect( page.getByText( 'A key is saved.' ) ).toBeVisible();
		// Control: the slice we look for is real, and it came from the key we submitted.
		expect( body.slice( 60, 100 ) ).toHaveLength( 40 );
		expect( privateKey.replace( /\s+/g, '' ) ).toContain( body.slice( 60, 100 ) );
		const html = await page.content();
		expect( html ).not.toContain( body );
		expect( html ).not.toContain( body.slice( 60, 100 ) );
		expect( html ).not.toContain( 'PRIVATE KEY' );

		const status = JSON.stringify( { time: 1767225600, type: 'URL_UPDATED', status: 'http', code: 403, message: 'Permission denied.' } );
		wpCli( `post meta update ${ jobId } perfcareers_indexing_status '${ status }' --format=json` );
		await admin.visitAdminPage( 'post.php', `post=${ jobId }&action=edit` );
		await expect( page.locator( '#perfcareers_details' ) ).toContainText( 'Google did not accept the update' );

		const toGoogle = outboundRequests().filter( ( request ) => /google/i.test( new URL( request.url ).host ) );
		expect( toGoogle, 'requests to a Google host' ).toEqual( [] );
	} );
} );
