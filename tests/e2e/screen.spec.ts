import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { panelFixture, testsCli, wpCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// The screen's main flow (SPEC F4, F6, F8, §12): a test rule is listed, Publish makes it live and shows the
// page-cache note, and safe mode brings the item back for a logged-out visitor.
const STORE_RULE = `eval '
use Performant\\ScriptManager\\Rules\\Rule;
use Performant\\ScriptManager\\Rules\\Store;
$owner = array( "type" => "plugin", "slug" => "perfsm-panel-fixture", "name" => "Panel Fixture Plugin" );
Store::add( new Rule( 0, "pfx-style", "style", array( "type" => "page", "path" => "/" ), "test", $owner, 1, time() ) );
'`;

test.describe( 'Screen', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		panelFixture( 'on' );
		wpCli( STORE_RULE );
	} );

	test.afterAll( () => {
		panelFixture( 'off' );
		testsCli( 'wp option delete perfsm_rules perfsm_log perfsm_settings --allow-root || true' );
	} );

	test( 'publishes a rule and turns safe mode on and off', async ( { page, request, baseURL } ) => {
		const visitor = async () => ( await ( await request.get( baseURL + '/', { headers: { cookie: '' } } ) ).text() );
		await page.goto( OUR_SCREEN! );
		const row = page.locator( '.perfsm-rules' ).getByRole( 'row', { name: /pfx-style/ } );
		await expect( row ).toContainText( 'Test' );

		await row.getByRole( 'button', { name: 'Publish' } ).click();
		await expect( page.locator( '.perfsm-rules' ).getByRole( 'row', { name: /pfx-style/ } ) ).toContainText( 'Published' );
		await expect( page.getByText( 'If a page cache is on, purge it' ) ).toBeVisible();
		expect( await visitor() ).not.toContain( 'panel-assets.css' );

		await page.getByRole( 'button', { name: 'Turn safe mode on' } ).click();
		await expect( page.getByText( 'Safe mode is on' ).first() ).toBeVisible();
		expect( await visitor() ).toContain( 'panel-assets.css' );

		await page.getByRole( 'button', { name: 'Turn safe mode off' } ).click();
		await expect( page.getByText( 'Safe mode is off.' ) ).toBeVisible();
		expect( await visitor() ).not.toContain( 'panel-assets.css' );
	} );
} );
