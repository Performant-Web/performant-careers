import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [];
// Core's job route carries our meta; its writes are refused below.
const JOB_ROUTE = '/wp-json/wp/v2/perfcareers_job';
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'job meta writes through REST are refused without rights or a valid nonce', async ( { browser, requestUtils, page, baseURL } ) => {
		const job = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/perfcareers_job',
			data: { title: 'Security probe job', status: 'publish', meta: { perfcareers_organisation: 'Acme' } },
		} ) ) as { id: number };
		const route = `${ JOB_ROUTE }/${ job.id }`;
		const write = { data: { meta: { perfcareers_organisation: 'Evil' } } };
		const organisation = async () => {
			const stored = ( await requestUtils.rest( { path: `/wp/v2/perfcareers_job/${ job.id }`, params: { context: 'edit' } } ) ) as { meta: { perfcareers_organisation: string } };
			return stored.meta.perfcareers_organisation;
		};

		// Anonymous: 401.
		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		expect( ( await visitor.request.post( route, write ) ).status(), 'anonymous' ).toBe( 401 );
		await visitor.close();

		// A subscriber with a valid REST nonce: 403.
		await requestUtils.createUser( { username: 'e2e_subscriber', email: 'e2e_subscriber@example.com', password: 'password', roles: [ 'subscriber' ] } ).catch( () => undefined );
		const sub = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		await submitLoginForm( await sub.newPage(), 'e2e_subscriber', 'password' );
		const nonce = await ( await sub.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text();
		const refused = await sub.request.post( route, { ...write, headers: { 'X-WP-Nonce': nonce } } );
		expect( refused.status(), 'subscriber with a valid nonce' ).toBe( 403 );
		await sub.close();

		// The administrator with a missing nonce (treated as signed out: 401) or a wrong one (403).
		const missing = await page.request.post( route, write );
		expect( missing.status(), 'administrator, no nonce' ).toBe( 401 );
		const wrong = await page.request.post( route, { ...write, headers: { 'X-WP-Nonce': 'wrong' } } );
		expect( wrong.status(), 'administrator, wrong nonce' ).toBe( 403 );

		expect( await organisation(), 'the stored value is unchanged' ).toBe( 'Acme' );
	} );
} );
