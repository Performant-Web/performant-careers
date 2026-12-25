import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';

/** The block editor keeps its Meta Boxes pane collapsed until it is opened. */
async function openPanel( page: Page ) {
	const panel = page.locator( '#perfcareers_details' );
	const pane = page.getByRole( 'region', { name: 'Meta Boxes' } ).getByRole( 'button', { name: 'Meta Boxes', expanded: false } );
	if ( await pane.count() ) {
		// The resize handle sits over the toggle, so a real click would hit it.
		await pane.dispatchEvent( 'click' );
	}
	await expect( panel ).toBeVisible();
	return panel;
}

test.describe( 'Add a job (F1)', () => {
	test( 'saves the fields and explains a bad apply link', async ( { admin, page, editor } ) => {
		await admin.createNewPost( { postType: 'perfcareers_job', title: 'Gardener', showWelcomeGuide: false } );
		const panel = await openPanel( page );
		await panel.getByLabel( 'Organisation' ).fill( 'Acme' );
		await panel.getByLabel( 'Location' ).fill( 'Leeds' );
		await panel.getByLabel( 'Apply link' ).fill( 'javascript:alert(1)' );
		await editor.publishPost();

		await page.reload();
		const reloaded = await openPanel( page );
		await expect( reloaded.getByLabel( 'Organisation' ) ).toHaveValue( 'Acme' );
		await expect( reloaded.getByLabel( 'Location' ) ).toHaveValue( 'Leeds' );
		await expect( reloaded.getByLabel( 'Apply link' ) ).toHaveValue( '' );
		await expect( reloaded.getByText( 'Add an apply link that starts with https://' ) ).toBeVisible();

		await reloaded.getByLabel( 'Apply link' ).fill( 'https://example.com/apply' );
		await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: /^(Update|Save)$/ } ).click();
		await expect( page.locator( '.components-snackbar', { hasText: /updated|saved/i } ) ).toBeVisible();
		await page.reload();
		await expect( ( await openPanel( page ) ).getByLabel( 'Apply link' ) ).toHaveValue( 'https://example.com/apply' );
	} );
} );
