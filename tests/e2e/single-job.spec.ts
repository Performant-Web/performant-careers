import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Admin, Editor } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

/** Y-m-d, days from today. Two days back keeps it clear of the site's time zone. */
function day( offset: number ): string {
	const date = new Date();
	date.setUTCDate( date.getUTCDate() + offset );
	return date.toISOString().slice( 0, 10 );
}

/**
 * Publish a job through the editor's Job details panel (its meta is not in the REST API) and return its URL.
 * The block editor keeps its Meta Boxes pane collapsed until it is opened.
 */
async function publishJob( { admin, editor, page }: { admin: Admin; editor: Editor; page: Page }, endDate: string ): Promise< string > {
	await admin.createNewPost( { postType: 'perfcareers_job', title: `Gardener ${ Date.now() }`, showWelcomeGuide: false } );
	const pane = page.getByRole( 'region', { name: 'Meta Boxes' } ).getByRole( 'button', { name: 'Meta Boxes', expanded: false } );
	if ( await pane.count() ) {
		await pane.dispatchEvent( 'click' );
	}
	const panel = page.locator( '#perfcareers_details' );
	await expect( panel ).toBeVisible();
	await panel.getByLabel( 'Apply link' ).fill( 'https://example.com/apply' );
	await panel.getByLabel( 'Closing date' ).fill( endDate );
	// The panel is saved by a second request after the post itself.
	const metaBoxesSaved = page.waitForResponse( ( response ) => response.url().includes( 'meta-box-loader' ) );
	await editor.publishPost();
	await metaBoxesSaved;
	const id = new URL( page.url() ).searchParams.get( 'post' );
	expect( id ).toBeTruthy();
	return `/?p=${ id }`;
}

test.describe( 'Single job page (F3, F5)', () => {
	test( 'an open job shows the Apply link', async ( { admin, editor, page } ) => {
		const url = await publishJob( { admin, editor, page }, day( 30 ) );

		const response = await page.goto( url );
		expect( response?.status() ).toBe( 200 );
		const apply = page.locator( 'a.perfcareers-apply' );
		await expect( apply ).toHaveAttribute( 'href', 'https://example.com/apply' );
		await expect( apply ).toHaveAttribute( 'rel', 'noopener' );
		await expect( page.getByText( 'This position is closed' ) ).toHaveCount( 0 );
	} );

	test( 'a job that has ended is closed with status 200', async ( { admin, editor, page } ) => {
		const url = await publishJob( { admin, editor, page }, day( -2 ) );

		const response = await page.goto( url );
		expect( response?.status() ).toBe( 200 );
		await expect( page.getByText( 'This position is closed' ) ).toBeVisible();
		await expect( page.locator( '.perfcareers-apply' ) ).toHaveCount( 0 );
		await expect( page.locator( 'script[type="application/ld+json"]' ) ).toHaveCount( 0 );
	} );
} );
