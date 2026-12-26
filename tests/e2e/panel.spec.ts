import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { panelFixture, testsCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// The panel's main flow (SPEC F1): the administrator opens a front-end page, clicks "Scripts on this
// page", and sees the fixture plugin's assets under its name, an other-host script with size "unknown",
// and the note about hand-printed scripts.
test.describe( 'Panel', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		panelFixture( 'on' );
	} );

	test.afterAll( () => {
		panelFixture( 'off' );
		testsCli( 'wp option delete perfsm_rules --allow-root || true' );
	} );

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

	test( 'saves a test rule for this page and warns before breaking a dependent', async ( { page, request, baseURL } ) => {
		await page.goto( '/' );
		await page.locator( '#wp-admin-bar-perfsm-inspect a' ).click();
		const panel = page.getByRole( 'region', { name: 'Scripts on this page' } );

		await panel.getByRole( 'checkbox', { name: 'Switch off pfx-style (style)' } ).check();
		await panel.getByRole( 'button', { name: 'Switch off' } ).click();
		await panel.getByRole( 'radio', { name: /This page/ } ).check();
		await panel.getByRole( 'button', { name: 'Save' } ).click();

		await expect( panel.getByText( /^pfx-style · style.*Test: only you see this/ ) ).toBeVisible();

		const home = await request.get( baseURL + '/', { headers: { cookie: '' } } );
		expect( await home.text() ).toContain( 'panel-assets.css' );
		const other = await request.get( baseURL + '/?s=none', { headers: { cookie: '' } } );
		expect( await other.text() ).toContain( 'panel-assets.css' );

		await panel.getByRole( 'checkbox', { name: 'Switch off pfx-base (script)' } ).check();
		await panel.getByRole( 'button', { name: 'Switch off' } ).click();
		await panel.getByRole( 'button', { name: 'Save' } ).click();
		await expect( panel.getByText( 'pfx-child needs pfx-base' ) ).toBeVisible();
		await panel.getByRole( 'button', { name: 'Switch these off too' } ).click();
		await expect( panel.getByText( 'pfx-child needs pfx-base' ) ).toHaveCount( 0 );
		await expect( panel.getByRole( 'checkbox', { name: 'Switch off pfx-child (script)' } ) ).toBeChecked();
	} );

	test( 'saves a handle pattern for phones and tablets', async ( { page } ) => {
		testsCli( 'wp option delete perfsm_rules --allow-root || true' );
		await page.goto( '/' );
		await page.locator( '#wp-admin-bar-perfsm-inspect a' ).click();
		const panel = page.getByRole( 'region', { name: 'Scripts on this page' } );

		await panel.getByRole( 'button', { name: /All items whose handle starts with/ } ).click();
		await panel.getByLabel( 'Handle starts with' ).fill( 'pfx-' );
		await expect( panel.getByText( 'Matches now: pfx-base, pfx-child, pfx-remote' ) ).toBeVisible();
		await panel.getByRole( 'radio', { name: /This page/ } ).check();
		await panel.getByRole( 'radio', { name: 'Phones and tablets only' } ).check();
		await panel.getByRole( 'button', { name: 'Save' } ).click();

		await expect( panel.getByText( /Page caches that do not vary by device/ ) ).toBeVisible();
		const rules = JSON.parse( testsCli( 'wp option get perfsm_rules --format=json --allow-root' ) );
		// The option holds the next id and the rules keyed by id.
		const list = Object.values( Object.values( rules )[ 1 ] as object );
		expect( list ).toHaveLength( 1 );
		expect( list[ 0 ] as object ).toMatchObject( { handle: 'pfx-*', kind: 'script', device: 'mobile' } );
	} );
} );
