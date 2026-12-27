import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Admin, Editor, RequestUtils } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

const JOBS = '/wp/v2/perfcareers_job';

/** Delete every job, so the list starts empty. Specs run one at a time (workers: 1). */
async function deleteAllJobs( requestUtils: RequestUtils ): Promise< void > {
	const jobs = await requestUtils.rest< Array< { id: number } > >( {
		path: JOBS,
		params: { status: 'publish,future,draft,pending,private', per_page: 100 },
	} );
	for ( const job of jobs ) {
		await requestUtils.rest( { method: 'DELETE', path: `${ JOBS }/${ job.id }`, params: { force: true } } );
	}
}

/**
 * Publish a job of a type through the editor's Job details panel (its meta is not in the REST API).
 * The block editor keeps its Meta Boxes pane collapsed until it is opened.
 */
async function publishJob( { admin, editor, page }: { admin: Admin; editor: Editor; page: Page }, title: string, type: string ): Promise< void > {
	await admin.createNewPost( { postType: 'perfcareers_job', title, showWelcomeGuide: false } );
	const pane = page.getByRole( 'region', { name: 'Meta Boxes' } ).getByRole( 'button', { name: 'Meta Boxes', expanded: false } );
	if ( await pane.count() ) {
		await pane.dispatchEvent( 'click' );
	}
	const panel = page.locator( '#perfcareers_details' );
	await expect( panel ).toBeVisible();
	await panel.getByLabel( 'Employment type' ).selectOption( type );
	// The panel is saved by a second request after the post itself.
	const metaBoxesSaved = page.waitForResponse( ( response ) => response.url().includes( 'meta-box-loader' ) );
	await editor.publishPost();
	await metaBoxesSaved;
}

test.describe( 'Job list filtered by employment type (F7)', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAllJobs( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await deleteAllJobs( requestUtils );
	} );

	test( 'the author picks a type; only open jobs of it show, with nothing of ours loaded', async ( { admin, editor, page, requestUtils } ) => {
		// Published in this order, so newest first is Chef, Waiter, Baker; a draft is never listed.
		await publishJob( { admin, editor, page }, 'Baker', 'FULL_TIME' );
		await publishJob( { admin, editor, page }, 'Waiter', 'PART_TIME' );
		await publishJob( { admin, editor, page }, 'Chef', 'FULL_TIME' );
		await requestUtils.rest( { method: 'POST', path: JOBS, data: { title: 'Draft cook', status: 'draft' } } );

		await admin.createNewPost( { postType: 'page', title: 'Full-time jobs', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await expect( editor.canvas.locator( 'ul.perfcareers-list a' ) ).toHaveText( [ 'Chef', 'Waiter', 'Baker' ] );
		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Employment type' ).selectOption( 'FULL_TIME' );
		// The editor preview is the server's list, filtered.
		await expect( editor.canvas.locator( 'ul.perfcareers-list a' ) ).toHaveText( [ 'Chef', 'Baker' ] );
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );
		expect( id ).toBeTruthy();

		await page.goto( `/?page_id=${ id }` );
		await expect( page.locator( 'ul.perfcareers-list > li.perfcareers-list__item > a' ) ).toHaveText( [ 'Chef', 'Baker' ] );

		// A visitor's ?type= changes nothing (SPEC §8 F7 Rules).
		await page.goto( `/?page_id=${ id }&type=PART_TIME` );
		await expect( page.locator( 'ul.perfcareers-list > li.perfcareers-list__item > a' ) ).toHaveText( [ 'Chef', 'Baker' ] );

		// SPEC §6.6: no script or stylesheet from us on the page.
		await expect( page.locator( 'script[src*="performant-careers"], link[href*="performant-careers"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[id*="performant-careers"], style[id*="performant-careers"]' ) ).toHaveCount( 0 );
	} );

	test( 'a type no open job has shows the empty text with status 200', async ( { admin, editor, page } ) => {
		await publishJob( { admin, editor, page }, 'Baker', 'FULL_TIME' );

		await admin.createNewPost( { postType: 'page', title: 'Volunteer roles', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Employment type' ).selectOption( 'VOLUNTEER' );
		await expect( editor.canvas.getByText( 'No open positions.' ) ).toBeVisible();
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );

		const response = await page.goto( `/?page_id=${ id }` );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'p.perfcareers-list__empty' ) ).toHaveText( 'No open positions.' );
		await expect( page.locator( 'ul.perfcareers-list' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[src*="performant-careers"], link[href*="performant-careers"]' ) ).toHaveCount( 0 );
	} );

	test( 'a hand-edited unknown type shows a warning in the editor and the empty text on the page', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { postType: 'page', title: 'Odd type', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list', attributes: { employmentType: 'BOGUS' } } );
		await expect( editor.canvas.getByText( 'No job has this type.' ) ).toBeVisible();
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );

		const response = await page.goto( `/?page_id=${ id }` );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'p.perfcareers-list__empty' ) ).toHaveText( 'No open positions.' );
	} );
} );
