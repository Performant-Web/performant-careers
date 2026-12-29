import { readFileSync } from 'node:fs';
import type { Page } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';

// Org pain suite, a11y (QUALITY §2): axe-core on our own screens, WCAG 2.2 AA, no serious or critical
// violation. Ours are Jobs → Settings (fresh, and after a refused key) and the Job details panel.
// The Jobs list and Categories are core's list tables, so they are not checked.
// axe-core comes from node_modules (it ships with the WordPress e2e utils); no package.json change.
const AXE_SOURCE = readFileSync( require.resolve( 'axe-core/axe.min.js' ), 'utf8' );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa' ];
const SETTINGS = 'post_type=perfcareers_job&page=perfcareers-settings';
const KEEP = 'Keep jobs when the plugin is deleted';
const TELL = 'Tell Google when a job is published, changed or closed';
const KEY = 'Google service-account key (JSON)';

/** Run axe on one container and return the serious and critical violations, one line each. */
async function violations( page: Page, include: string ): Promise< string[] > {
	await page.evaluate( AXE_SOURCE );
	return page.evaluate(
		async ( { include: selector, tags } ) => {
			// eslint-disable-next-line @typescript-eslint/no-explicit-any
			const axe = ( window as any ).axe;
			const result = await axe.run( { include: [ [ selector ] ] }, { runOnly: { type: 'tag', values: tags } } );
			return result.violations
				.filter( ( v: { impact: string } ) => v.impact === 'serious' || v.impact === 'critical' )
				.map( ( v: { id: string; impact: string; nodes: { target: unknown[] }[] } ) => `${ v.impact } ${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ' | ' ) }` );
		},
		{ include, tags: TAGS }
	);
}

/** True when the focused element shows an outline or a box shadow. */
async function focusIsVisible( page: Page ): Promise< boolean > {
	return page.evaluate( () => {
		const style = getComputedStyle( document.activeElement as Element );
		return ( style.outlineStyle !== 'none' && parseFloat( style.outlineWidth ) > 0 ) || style.boxShadow !== 'none';
	} );
}

test.describe( 'Accessibility of our screens', () => {
	test.beforeAll( () => {
		wpCli( 'option delete perfcareers_indexing_enabled' );
		wpCli( 'option delete perfcareers_indexing_key' );
	} );

	test.afterAll( () => {
		wpCli( 'option delete perfcareers_indexing_enabled' );
		wpCli( 'option delete perfcareers_indexing_key' );
	} );

	test( 'Job settings, fresh site: no serious violation, keyboard order', async ( { admin, page } ) => {
		wpCli( 'option update perfcareers_indexing_enabled 1' ); // The "Add your Google key" hint shows once Tell Google is on.
		await admin.visitAdminPage( 'edit.php', SETTINGS );
		await expect( page.getByText( 'Add your Google key to start.' ) ).toBeVisible();
		expect( await violations( page, '#wpbody-content' ) ).toEqual( [] );

		// Tab from the heading: Keep data, Tell Google, the key box, Save, each with a visible focus.
		await page.evaluate( () => ( document.querySelector( '.wrap h1' ) as HTMLElement ).setAttribute( 'tabindex', '-1' ) );
		await page.locator( '.wrap h1' ).focus();
		const order = [ page.getByLabel( KEEP ), page.getByLabel( TELL ), page.getByLabel( KEY ), page.getByRole( 'button', { name: 'Save Changes' } ) ];
		for ( const control of order ) {
			await page.keyboard.press( 'Tab' );
			await expect( control ).toBeFocused();
			expect( await focusIsVisible( page ) ).toBe( true );
		}
	} );

	test( 'Job settings, after a refused key: no serious violation', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'edit.php', SETTINGS );
		await page.getByLabel( KEY ).fill( 'this is not a key' );
		await page.getByRole( 'button', { name: 'Save Changes' } ).click();
		await expect( page.locator( '#wpbody-content .notice-error, #wpbody-content .error' ).first() ).toBeVisible();
		expect( await violations( page, '#wpbody-content' ) ).toEqual( [] );
	} );

	test( 'Job details panel on a new job: no serious violation', async ( { admin, page } ) => {
		await admin.createNewPost( { postType: 'perfcareers_job', title: 'Gardener', showWelcomeGuide: false } );
		// The block editor keeps its Meta Boxes pane collapsed until it is opened.
		const pane = page.getByRole( 'region', { name: 'Meta Boxes' } ).getByRole( 'button', { name: 'Meta Boxes', expanded: false } );
		if ( await pane.count() ) {
			await pane.dispatchEvent( 'click' ); // The resize handle sits over the toggle.
		}
		await expect( page.locator( '#perfcareers_details' ) ).toBeVisible();
		expect( await violations( page, '#perfcareers_details' ) ).toEqual( [] );
	} );
} );
