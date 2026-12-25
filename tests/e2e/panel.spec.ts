import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { panelFixture } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The panel's main flow (SPEC F1): the administrator opens a front-end page, clicks "Scripts on this
// page", and sees the fixture plugin's assets under its name, an other-host script with size "unknown",
// and the note about hand-printed scripts.
test.describe( 'Panel', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		panelFixture( 'on' );
	} );

	test.afterAll( () => panelFixture( 'off' ) );

	test( 'lists what the page loaded, grouped by owner', async ( { page } ) => {
		await page.goto( '/' );
		await page.locator( '#wp-admin-bar-perfsm-inspect a' ).click();

		const panel = page.getByRole( 'region', { name: 'Scripts on this page' } );
		await expect( panel ).toBeVisible();
		await expect( panel.getByRole( 'heading', { name: 'Panel Fixture Plugin' } ) ).toBeVisible();
		await expect( panel.getByText( /^pfx-base · script/ ) ).toBeVisible();
		await expect( panel.getByText( /^pfx-child · script.*Needs: pfx-base/ ) ).toBeVisible();
		await expect( panel.getByText( /^pfx-style · style/ ) ).toBeVisible();
		await expect( panel.getByText( /^pfx-remote · script · unknown/ ) ).toBeVisible();
		await expect( panel.getByText( 'Scripts and styles printed directly into the page are not listed here' ) ).toBeVisible();
	} );
} );
