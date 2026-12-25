import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, clearDebugLog, ourLogLines, panelFixture, readDebugLog, wpCli } from './utils/debug-log';
import { setPluginStatus } from './utils/main-flow';

// P3 (SPEC §3, §11, §15.5): a published rule still removes the item when a file-combining optimisation
// plugin runs after us. The fixture's style and script each hold a marker that survives minifying (a
// string value, not a comment); with a rule published, no marker may be in the final HTML or in any
// same-host CSS or JS file the page references, combined files included.
const STYLE_MARKER = 'perfsm-fixture-style';
const SCRIPT_MARKER = 'perfsm-fixture-script';
const RULED = '/optimiser-ruled/';
const PLAIN = '/optimiser-plain/';

const OPTIMISERS = {
	litespeed: { slug: 'litespeed-cache', version: '7.9.5' },
	autoptimize: { slug: 'autoptimize', version: '3.1.18' },
} as const;
type Optimiser = keyof typeof OPTIMISERS;

const SETTINGS: Record< Optimiser, string[] > = {
	litespeed: [
		'option update litespeed.conf.optm-css_min 1',
		'option update litespeed.conf.optm-css_comb 1',
		'option update litespeed.conf.optm-js_min 1',
		'option update litespeed.conf.optm-js_comb 1',
	],
	autoptimize: [
		'option update autoptimize_css on',
		'option update autoptimize_css_aggregate on',
		'option update autoptimize_js on',
		'option update autoptimize_js_aggregate on',
	],
};

// Rules are stored through our own Store, so the index is rebuilt as it is on a real save.
const ADD_RULES = `eval '
use Performant\\ScriptManager\\Rules\\Rule;
use Performant\\ScriptManager\\Rules\\Store;
$owner = array( "type" => "plugin", "slug" => "perfsm-panel-fixture", "name" => "Panel Fixture Plugin" );
$add = static function ( string $handle, string $kind, array $scope ) use ( $owner ) {
	Store::add( new Rule( 0, $handle, $kind, $scope, "live", $owner, 1, time() ) );
};
$add( "pfx-style", "style", array( "type" => "page", "path" => "/optimiser-ruled" ) );
$add( "pfx-child", "script", array( "type" => "pattern", "pattern" => "/optimiser-r*" ) );
$add( "pfx-base", "script", array( "type" => "pattern", "pattern" => "/optimiser-r*" ) );
'`;

/** Install and set up the optimisers; false when wordpress.org cannot be reached from the site (the spec then skips). */
function setUp( names: Optimiser[] ): boolean {
	for ( const name of names ) {
		const { slug, version } = OPTIMISERS[ name ];
		wpCli( `plugin install ${ slug } --version=${ version }` );
		if ( ! testsCli( `test -d wp-content/plugins/${ slug } && echo yes || true` ).includes( 'yes' ) ) {
			return false;
		}
		wpCli( `plugin activate ${ slug }` );
		SETTINGS[ name ].forEach( ( command ) => wpCli( command ) );
	}
	return true;
}

function tearDown(): void {
	for ( const { slug } of Object.values( OPTIMISERS ) ) {
		wpCli( `plugin deactivate ${ slug }` );
		wpCli( `plugin delete ${ slug }` );
	}
	wpCli( 'option delete autoptimize_css autoptimize_css_aggregate autoptimize_js autoptimize_js_aggregate' );
	wpCli( 'option list --search=litespeed.conf.* --field=option_name | xargs -r -n1 wp option delete' );
}

/** The page's HTML plus every same-host stylesheet and script it references, as one text per source. */
async function served( baseURL: string, path: string ): Promise< Record< string, string > > {
	const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
	// Optimisers build their files on the first requests; the third shows what they settle on.
	let html = '';
	for ( let i = 0; i < 3; i++ ) {
		html = await ( await visitor.get( path ) ).text();
	}
	const texts: Record< string, string > = { html };
	const references = [
		...html.matchAll( /<link\b(?=[^>]*\brel=["'](?:stylesheet|preload)["'])[^>]*\bhref=["']([^"']+)["'][^>]*>/gi ),
		...html.matchAll( /<script\b[^>]*\bsrc=["']([^"']+)["'][^>]*>/gi ),
	]
		.map( ( match ) => new URL( match[ 1 ].replace( /&#038;|&amp;/g, '&' ), baseURL ) )
		.filter( ( url ) => url.origin === new URL( baseURL ).origin ); // optimisers may serve combined files as .php
	for ( const url of new Set( references.map( ( u ) => u.href ) ) ) {
		const response = await visitor.get( url );
		if ( response.ok() ) {
			texts[ url ] = await response.text();
		}
	}
	await visitor.dispose();
	return texts;
}

function hasMarker( texts: Record< string, string > ): { style: boolean; script: boolean } {
	const all = Object.values( texts ).join( '\n' );
	return { style: all.includes( STYLE_MARKER ), script: all.includes( SCRIPT_MARKER ) };
}

const CASES: { title: string; names: Optimiser[] }[] = [
	{ title: 'LiteSpeed Cache', names: [ 'litespeed' ] },
	{ title: 'Autoptimize', names: [ 'autoptimize' ] },
	{ title: 'LiteSpeed Cache and Autoptimize together', names: [ 'litespeed', 'autoptimize' ] },
];

test.describe( 'Optimisation plugins that combine files', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		panelFixture( 'on' );
		for ( const slug of [ 'optimiser-ruled', 'optimiser-plain' ] ) {
			wpCli( `post create --post_type=page --post_status=publish --post_title=${ slug } --post_name=${ slug }` );
		}
		wpCli( ADD_RULES );
		clearDebugLog();
	} );

	test.afterAll( () => {
		tearDown();
		wpCli( 'option delete perfsm_rules perfsm_index' );
		wpCli( 'post list --post_type=page --name=optimiser-ruled --format=ids | xargs -r wp post delete --force' );
		wpCli( 'post list --post_type=page --name=optimiser-plain --format=ids | xargs -r wp post delete --force' );
		panelFixture( 'off' );
	} );

	for ( const { title, names } of CASES ) {
		test( `with ${ title }, a published rule leaves no trace of the item`, async ( { baseURL } ) => {
			const installed = setUp( names );
			test.skip( ! installed, 'The optimisation plugins could not be installed from wordpress.org here.' );
			try {
				const plain = hasMarker( await served( baseURL!, PLAIN ) );
				expect( plain, 'without a rule the markers are found, so this check can fail' ).toEqual( { style: true, script: true } );

				const ruled = hasMarker( await served( baseURL!, RULED ) );
				expect( ruled.style, 'style marker absent from HTML and files' ).toBe( false );
				expect( ruled.script, 'script marker absent from HTML and files' ).toBe( false );

				expect( ourLogLines( readDebugLog() ), 'nothing new from our plugin in debug.log' ).toEqual( [] );
			} finally {
				tearDown();
			}
		} );
	}
} );
