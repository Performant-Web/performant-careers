import { randomBytes } from 'node:crypto';
import { request, type APIRequestContext, type Page } from '@playwright/test';
import { test, expect, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import { isListed, phpDate, placeText, siteDay, siteOffsetMinutes, type StoredJob } from './utils/job-facts';

/*
 * QUALITY §9 accuracy: what visitors see (the list, the job page, the JobPosting block) is compared with the
 * stored post and meta, read back as an editor, never with text written in this file (#62).
 */

const JOBS = '/wp/v2/perfcareers_job';
const DESCRIPTION = '<!-- wp:paragraph --><p>Facts check job.</p><!-- /wp:paragraph -->';
const COMPANY = { perfcareers_organisation: 'Facts Org Ltd', perfcareers_apply: 'https://example.com/apply' };

type Created = { jobs: number[]; page: number; editor: number; editorUtils: RequestUtils; context: APIRequestContext };
let created: Created | undefined;

/** One job through REST; the end date is set later, once the site's time zone is known. */
async function createJob( requestUtils: RequestUtils, title: string, status: string, date: string, meta: Record< string, string > ): Promise< StoredJob > {
	return requestUtils.rest< StoredJob >( { method: 'POST', path: JOBS, data: { title, status, date, content: DESCRIPTION, meta: { ...COMPANY, ...meta } } } );
}

/** An editor account and a REST client logged in as it. */
async function editorClient( requestUtils: RequestUtils, baseURL: string ) {
	const username = `facts-editor-${ Date.now() }`;
	const password = randomBytes( 24 ).toString( 'base64url' );
	const user = await requestUtils.rest< { id: number } >( {
		method: 'POST',
		path: '/wp/v2/users',
		data: { username, password, email: `${ username }@example.com`, roles: [ 'editor' ] },
	} );
	const context = await request.newContext( { baseURL } );
	const editorUtils = new RequestUtils( context, { user: { username, password } } );
	await editorUtils.setupRest();
	return { id: user.id, editorUtils, context };
}

type JobPosting = {
	title: string;
	datePosted: string;
	hiringOrganization: { name: string };
	jobLocation?: { address: Record< string, string > };
	jobLocationType?: string;
	applicantLocationRequirements?: { name: string };
};

/** The JSON-LD JobPosting on a page, or null. */
async function jobPosting( page: Page ): Promise< JobPosting | null > {
	const blocks = await page.locator( 'script[type="application/ld+json"]' ).allTextContents();
	const postings = blocks.map( ( text ) => JSON.parse( text ) as JobPosting & { '@type': string } ).filter( ( data ) => data[ '@type' ] === 'JobPosting' );
	return postings[ 0 ] ?? null;
}

test.describe( 'Job facts match the stored job (QUALITY §9)', () => {
	test.afterEach( async ( { requestUtils } ) => {
		if ( ! created ) {
			return;
		}
		for ( const id of created.jobs ) {
			await requestUtils.rest( { method: 'DELETE', path: `${ JOBS }/${ id }`, params: { force: true } } );
		}
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ created.page }`, params: { force: true } } );
		await created.context.dispose();
		const me = await requestUtils.rest< { id: number } >( { path: '/wp/v2/users/me' } );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ created.editor }`, params: { force: true, reassign: me.id } } );
		created = undefined;
	} );

	test( 'the list, the job pages and the JobPosting data say what is stored', async ( { page, requestUtils, baseURL } ) => {
		// Known state: an open job, a remote job, one closing today, an expired one and a draft.
		const open = await createJob( requestUtils, 'Facts Gardener', 'publish', '2025-03-04T09:00:00', {
			perfcareers_location: 'Leeds',
			perfcareers_region: 'West Yorkshire',
			perfcareers_country: 'GB',
			perfcareers_employment_type: 'FULL_TIME',
			perfcareers_salary_min: '30000',
			perfcareers_salary_max: '40000',
			perfcareers_salary_currency: 'GBP',
			perfcareers_salary_unit: 'YEAR',
		} );
		const remote = await createJob( requestUtils, 'Facts Remote Developer', 'publish', '2025-03-06T09:00:00', { perfcareers_remote: '1', perfcareers_country: 'GB' } );
		const today = await createJob( requestUtils, 'Facts Baker', 'publish', '2025-03-05T09:00:00', { perfcareers_location: 'York' } );
		const expired = await createJob( requestUtils, 'Facts Porter', 'publish', '2025-03-07T09:00:00', { perfcareers_location: 'Hull' } );
		const draft = await createJob( requestUtils, 'Facts Draft', 'draft', '2025-03-08T09:00:00', { perfcareers_location: 'Selby' } );
		const listPage = await requestUtils.rest< { id: number; link: string } >( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'Facts careers', status: 'publish', content: '<!-- wp:performant-careers/job-list /-->' },
		} );
		const editor = await editorClient( requestUtils, baseURL! );
		created = { jobs: [ open.id, remote.id, today.id, expired.id, draft.id ], page: listPage.id, editor: editor.id, ...editor };

		// End dates in the site's time zone (Expiry: the end date is the last open day).
		const offset = siteOffsetMinutes( open );
		const ends: Record< number, string > = { [ open.id ]: siteDay( offset, 30 ), [ remote.id ]: siteDay( offset, 30 ), [ today.id ]: siteDay( offset ), [ expired.id ]: siteDay( offset, -2 ), [ draft.id ]: siteDay( offset, 30 ) };
		for ( const [ id, end ] of Object.entries( ends ) ) {
			await requestUtils.rest( { method: 'POST', path: `${ JOBS }/${ id }`, data: { meta: { perfcareers_end_date: end } } } );
		}

		// Source of truth: every job as stored, read as an editor; and the site's date format.
		const stored = await editor.editorUtils.rest< StoredJob[] >( { path: JOBS, params: { status: 'any', context: 'edit', per_page: 100 } } );
		const byId = new Map( stored.map( ( job ) => [ job.id, job ] ) );
		const { date_format: dateFormat } = await requestUtils.rest< { date_format: string } >( { path: '/wp/v2/settings' } );
		const siteToday = siteDay( offset );

		// List: exactly the published jobs whose end date has not passed, newest first by post_date (SPEC §8 F2); title and place from meta.
		const expected = stored
			.filter( ( job ) => isListed( job, siteToday ) )
			.sort( ( a, b ) => ( a.date < b.date ? 1 : a.date > b.date ? -1 : 0 ) )
			.map( ( job ) => ( { title: job.title.raw, place: placeText( job.meta ) } ) );
		expect( expected.map( ( job ) => job.title ) ).toEqual( expect.arrayContaining( [ 'Facts Remote Developer', 'Facts Baker', 'Facts Gardener' ] ) );
		await page.goto( listPage.link );
		const shown = await page.locator( 'ul.perfcareers-list > li.perfcareers-list__item' ).evaluateAll( ( items ) =>
			items.map( ( item ) => ( {
				title: item.querySelector( 'a' )?.textContent ?? '',
				place: item.querySelector( '.perfcareers-list__place' )?.textContent ?? '',
			} ) )
		);
		expect( shown ).toEqual( expected );

		// Open job page: organisation, place and "Apply by" from meta, the date in the site's date_format.
		const openJob = byId.get( open.id )!;
		await page.goto( openJob.link );
		const facts = page.locator( '.perfcareers-job__meta li' );
		await expect( facts ).toContainText( [ openJob.meta.perfcareers_organisation ] ); // meta: organisation.
		await expect( facts ).toContainText( [ placeText( openJob.meta ) ] ); // meta: location, region, country.
		await expect( facts ).toContainText( [ `Apply by ${ phpDate( openJob.meta.perfcareers_end_date, dateFormat ) }` ] ); // meta: end date; settings: date_format.
		await expect( page.locator( 'a.perfcareers-apply' ) ).toHaveAttribute( 'href', openJob.meta.perfcareers_apply ); // meta: apply link.

		// Open job JSON-LD: title, datePosted, hiringOrganization and jobLocation from the post and meta.
		const posting = await jobPosting( page );
		expect( posting ).not.toBeNull();
		expect( posting!.title ).toBe( openJob.title.raw ); // post: title.
		expect( Date.parse( posting!.datePosted ) ).toBe( Date.parse( `${ openJob.date_gmt }Z` ) ); // post: date (as GMT).
		expect( posting!.hiringOrganization.name ).toBe( openJob.meta.perfcareers_organisation ); // meta: organisation.
		expect( posting!.jobLocation?.address ).toMatchObject( {
			addressLocality: openJob.meta.perfcareers_location, // meta: location.
			addressRegion: openJob.meta.perfcareers_region, // meta: region.
			addressCountry: openJob.meta.perfcareers_country, // meta: country.
		} );

		// Remote job: "Remote" on the page; jobLocationType and the applicant country in the JSON-LD.
		const remoteJob = byId.get( remote.id )!;
		await page.goto( remoteJob.link );
		await expect( page.locator( '.perfcareers-job__meta li' ) ).toContainText( [ placeText( remoteJob.meta ) ] ); // meta: remote.
		const remotePosting = await jobPosting( page );
		expect( remotePosting ).not.toBeNull();
		expect( remotePosting!.title ).toBe( remoteJob.title.raw ); // post: title.
		expect( remotePosting!.jobLocationType ).toBe( 'TELECOMMUTE' ); // meta: remote.
		expect( remotePosting!.applicantLocationRequirements?.name ).toBe( remoteJob.meta.perfcareers_country ); // meta: country.
		expect( remotePosting!.jobLocation ).toBeUndefined(); // meta: remote, so no address.

		// Closing today: still open, "Apply by" today in the site's time zone (Expiry).
		const todayJob = byId.get( today.id )!;
		await page.goto( todayJob.link );
		await expect( page.locator( '.perfcareers-job__meta li' ) ).toContainText( [ `Apply by ${ phpDate( todayJob.meta.perfcareers_end_date, dateFormat ) }` ] ); // meta: end date.
		await expect( page.locator( 'a.perfcareers-apply' ) ).toHaveCount( 1 );

		// Expired job: status 200, "This position is closed", no apply link, no JobPosting (F5, F4).
		const expiredJob = byId.get( expired.id )!;
		expect( expiredJob.meta.perfcareers_end_date < siteToday ).toBe( true ); // meta: end date has passed.
		const response = await page.goto( expiredJob.link );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( '.perfcareers-closed' ) ).toHaveText( 'This position is closed' );
		await expect( page.locator( '.perfcareers-apply' ) ).toHaveCount( 0 );
		await expect( page.getByText( /Apply by/ ) ).toHaveCount( 0 );
		expect( await jobPosting( page ) ).toBeNull();
	} );
} );
