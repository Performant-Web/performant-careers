import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { RequestUtils } from '@wordpress/e2e-test-utils-playwright';

const JOBS = '/wp/v2/perfcareers_job';
const CATEGORIES = '/wp/v2/perfcareers_category';

/** Delete every job and category, so the list starts empty. Specs run one at a time (workers: 1). */
async function deleteAll( requestUtils: RequestUtils ): Promise< void > {
	const jobs = await requestUtils.rest< Array< { id: number } > >( {
		path: JOBS,
		params: { status: 'publish,future,draft,pending,private', per_page: 100 },
	} );
	for ( const job of jobs ) {
		await requestUtils.rest( { method: 'DELETE', path: `${ JOBS }/${ job.id }`, params: { force: true } } );
	}
	const terms = await requestUtils.rest< Array< { id: number } > >( { path: CATEGORIES, params: { per_page: 100, hide_empty: false } } );
	for ( const term of terms ) {
		await requestUtils.rest( { method: 'DELETE', path: `${ CATEGORIES }/${ term.id }`, params: { force: true } } );
	}
}

/** A category; returns its id. */
async function category( requestUtils: RequestUtils, name: string, slug: string ): Promise< number > {
	const term = await requestUtils.rest< { id: number } >( { method: 'POST', path: CATEGORIES, data: { name, slug } } );
	return term.id;
}

/** A published job in one category, dated so the list order is known. */
async function job( requestUtils: RequestUtils, title: string, date: string, term: number, status = 'publish' ): Promise< void > {
	await requestUtils.rest( { method: 'POST', path: JOBS, data: { title, date, status, perfcareers_category: [ term ] } } );
}

test.describe( 'Job list fixed to a category (F9)', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAll( requestUtils );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await deleteAll( requestUtils );
	} );

	test( 'the author picks a category; only its open jobs show, with nothing of ours loaded', async ( { admin, editor, page, requestUtils } ) => {
		const kitchen = await category( requestUtils, 'Kitchen', 'kitchen' );
		const floor = await category( requestUtils, 'Floor', 'floor' );
		await category( requestUtils, 'Bar', 'bar' );
		await job( requestUtils, 'Baker', '2025-12-01T10:00:00', kitchen );
		await job( requestUtils, 'Waiter', '2025-12-10T10:00:00', floor );
		await job( requestUtils, 'Chef', '2025-12-20T10:00:00', kitchen );
		await job( requestUtils, 'Draft cook', '2025-12-25T10:00:00', kitchen, 'draft' );

		await admin.createNewPost( { postType: 'page', title: 'Kitchen jobs', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await expect( editor.canvas.locator( 'ul.perfcareers-list a' ) ).toHaveText( [ 'Chef', 'Waiter', 'Baker' ] );
		await editor.openDocumentSettingsSidebar();
		const select = page.getByLabel( 'Category', { exact: true } );
		// Every category by name, including one no job has.
		await expect( select.locator( 'option' ) ).toHaveText( [ 'All categories', 'Bar', 'Floor', 'Kitchen' ] );
		await select.selectOption( 'kitchen' );
		await expect( editor.canvas.locator( 'ul.perfcareers-list a' ) ).toHaveText( [ 'Chef', 'Baker' ] );
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );
		expect( id ).toBeTruthy();

		const response = await page.goto( `/?page_id=${ id }` );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'ul.perfcareers-list > li.perfcareers-list__item > a' ) ).toHaveText( [ 'Chef', 'Baker' ] );

		// A visitor's ?category= changes nothing (SPEC §8 F9).
		await page.goto( `/?page_id=${ id }&category=floor` );
		await expect( page.locator( 'ul.perfcareers-list > li.perfcareers-list__item > a' ) ).toHaveText( [ 'Chef', 'Baker' ] );

		// SPEC §6.6: no script or stylesheet from us on the page.
		await expect( page.locator( 'script[src*="performant-careers"], link[href*="performant-careers"]' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[id*="performant-careers"], style[id*="performant-careers"]' ) ).toHaveCount( 0 );
	} );

	test( 'a category no open job has shows the empty text with status 200', async ( { admin, editor, page, requestUtils } ) => {
		const kitchen = await category( requestUtils, 'Kitchen', 'kitchen' );
		await category( requestUtils, 'Bar', 'bar' );
		await job( requestUtils, 'Baker', '2025-12-01T10:00:00', kitchen );

		await admin.createNewPost( { postType: 'page', title: 'Bar jobs', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list' } );
		await editor.openDocumentSettingsSidebar();
		await page.getByLabel( 'Category', { exact: true } ).selectOption( 'bar' );
		await expect( editor.canvas.getByText( 'No open positions.' ) ).toBeVisible();
		await editor.publishPost();
		const id = new URL( page.url() ).searchParams.get( 'post' );

		const response = await page.goto( `/?page_id=${ id }` );
		expect( response?.status() ).toBe( 200 );
		await expect( page.locator( 'p.perfcareers-list__empty' ) ).toHaveText( 'No open positions.' );
		await expect( page.locator( 'ul.perfcareers-list' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[src*="performant-careers"], link[href*="performant-careers"]' ) ).toHaveCount( 0 );
	} );

	test( 'a saved slug no category has shows a warning in the editor', async ( { admin, editor, requestUtils } ) => {
		await category( requestUtils, 'Kitchen', 'kitchen' );
		await admin.createNewPost( { postType: 'page', title: 'Gone category', showWelcomeGuide: false } );
		await editor.insertBlock( { name: 'performant-careers/job-list', attributes: { category: 'deleted-one' } } );
		await expect( editor.canvas.getByText( 'No job has this category.' ) ).toBeVisible();
		await expect( editor.canvas.getByText( 'No open positions.' ) ).toBeVisible();
	} );
} );
