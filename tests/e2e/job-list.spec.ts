import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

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

test.describe( 'Job list block (F2)', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAllJobs( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await deleteAllJobs( requestUtils );
	} );

	test( 'lists open jobs newest first, shows the empty text, loads nothing of ours', async ( { admin, editor, page, requestUtils } ) => {
		await admin.createNewPost( { postType: 'page', title: 'Careers', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await expect( editor.canvas.getByText( 'No open positions.' ) ).toBeVisible();
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );
		expect( id ).toBeTruthy();

		// No open jobs: the empty text.
		await page.goto( `/?page_id=${ id }` );
		await expect( page.locator( 'p.perfcareers-list__empty' ) ).toHaveText( 'No open positions.' );
		await expect( page.locator( 'ul.perfcareers-list' ) ).toHaveCount( 0 );

		// Two open jobs and a draft: the open ones, newest first, each linking to its page.
		for ( const [ title, date ] of [
			[ 'Gardener', '2026-01-01T10:00:00' ],
			[ 'Baker', '2026-02-01T10:00:00' ],
		] ) {
			await requestUtils.rest( { method: 'POST', path: JOBS, data: { title, date, status: 'publish' } } );
		}
		await requestUtils.rest( { method: 'POST', path: JOBS, data: { title: 'Draft job', status: 'draft' } } );

		await page.goto( `/?page_id=${ id }` );
		const links = page.locator( 'ul.perfcareers-list > li.perfcareers-list__item > a' );
		await expect( links ).toHaveText( [ 'Baker', 'Gardener' ] );
		await links.first().click();
		await expect( page ).toHaveTitle( /Baker/ );
		await page.goBack();

		// SPEC §6.6: no script or stylesheet from us on the page.
		await expect( page.locator( 'script[src*="performant-careers"], link[href*="performant-careers"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[id*="performant-careers"], style[id*="performant-careers"]' ) ).toHaveCount( 0 );
	} );

	test( 'a custom empty text is shown when no jobs are open', async ( { admin, editor, page } ) => {
		await admin.createNewPost( { postType: 'page', title: 'Careers soon', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Text when no jobs are open' ).fill( 'Check back soon.' );
		await expect( editor.canvas.getByText( 'Check back soon.' ) ).toBeVisible();
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );

		await page.goto( `/?page_id=${ id }` );
		await expect( page.locator( 'p.perfcareers-list__empty' ) ).toHaveText( 'Check back soon.' );
	} );
} );
