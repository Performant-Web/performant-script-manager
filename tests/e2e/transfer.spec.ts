import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { OUR_SCREEN, setPluginStatus } from './utils/main-flow';

// Export and import, main flow (SPEC F14, §12): export two published rules, delete them, import the file.
const STORE_RULES = `eval '
use Performant\\ScriptManager\\Rules\\Rule;
use Performant\\ScriptManager\\Rules\\Store;
$owner = array( "type" => "wordpress", "slug" => "", "name" => "" );
Store::add( new Rule( 0, "jquery", "script", array( "type" => "page", "path" => "/" ), "live", $owner, 1, time() ) );
Store::add( new Rule( 0, "wp-embed", "script", array( "type" => "page", "path" => "/" ), "live", $owner, 1, time() ) );
'`;

test.describe( 'Transfer', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		wpCli( STORE_RULES );
	} );

	test.afterAll( () => {
		testsCli( 'wp option delete perfsm_rules perfsm_log perfsm_settings --allow-root || true' );
	} );

	test( 'exports the rules, and imports them again as test rules', async ( { page } ) => {
		await page.goto( OUR_SCREEN! );
		const download = page.waitForEvent( 'download' );
		await page.getByRole( 'button', { name: 'Export rules' } ).click();
		const file = await ( await download );
		const path = await file.path();

		testsCli( 'wp option delete perfsm_rules --allow-root' );
		await page.goto( OUR_SCREEN! );
		await page.getByLabel( 'Import rules' ).setInputFiles( path );
		await page.getByRole( 'button', { name: 'Import', exact: true } ).click();

		await expect( page.getByText( '2 added, 0 skipped' ) ).toBeVisible();
		const rows = page.locator( '.perfsm-rules tbody tr' );
		await expect( rows ).toHaveCount( 2 );
		await expect( rows.nth( 0 ) ).toContainText( 'Test' );
		await expect( rows.nth( 1 ) ).toContainText( 'Test' );
	} );
} );
