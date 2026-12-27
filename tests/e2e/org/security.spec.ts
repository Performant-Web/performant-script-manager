import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { APIRequestContext } from '@playwright/test';
import { securityProbe, wpCli } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';
import { submitLoginForm } from '../utils/login';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const NS = '/performant-script-manager/v1';
const REST: string[] = [
	NS, // WordPress's own namespace index: public by design, it lists the routes and changes nothing.
	`${ NS }/rules`,
	`${ NS }/rules/publish`,
	`${ NS }/rules/(?P<id>\\d+)/publish`,
	`${ NS }/rules/(?P<id>\\d+)`,
	`${ NS }/undo/(?P<log_id>\\d+)`,
	`${ NS }/safe`,
	`${ NS }/inspect`,
	`${ NS }/export`,
	`${ NS }/import`,
];
// One request per route (the namespace index aside); each must be refused before it does anything.
const CALLS: { method: string; route: string; body?: object }[] = [
	{ method: 'POST', route: '/rules', body: { items: [ { handle: 'jquery', kind: 'script', owner: { type: 'wordpress' } } ], scope: { type: 'page', path: '/' } } },
	{ method: 'POST', route: '/rules/publish' },
	{ method: 'POST', route: '/rules/1/publish' },
	{ method: 'DELETE', route: '/rules/1' },
	{ method: 'POST', route: '/undo/1' },
	{ method: 'POST', route: '/safe', body: { on: true } },
	{ method: 'GET', route: '/inspect&url=%2F' },
	{ method: 'GET', route: '/export' },
	{ method: 'POST', route: '/import', body: { content: '{}' } },
];
const SUBSCRIBER = 'perfsm-e2e-subscriber';
const SUBSCRIBER_PASS = 'perfsm-e2e-subscriber-pass';
const AJAX: string[] = [];
// The settings form on Tools → Script Manager (Admin\Screen, #46).
const ADMIN_POST: string[] = [ 'admin_post_perfsm_settings' ];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
		// A run that was killed leaves the user behind; clear it so `user create` cannot fail.
		wpCli( `user delete ${ SUBSCRIBER } --yes` ); // wpCli ignores a missing user.
		wpCli( `user create ${ SUBSCRIBER } ${ SUBSCRIBER }@example.com --role=subscriber --user_pass=${ SUBSCRIBER_PASS }` );
	} );

	test.afterAll( () => {
		securityProbe( 'off' );
		wpCli( `user delete ${ SUBSCRIBER } --yes` );
	} );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( [ ...found.rest ].sort(), 'REST routes of ours (add them to this spec)' ).toEqual( [ ...REST ].sort() );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'REST routes refuse visitors, subscribers and a missing or wrong nonce, and nothing changes', async ( { page, browser, baseURL } ) => {
		const before = ourOptions();
		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		await expectRefused( visitor.request, '', [ 401 ], 'anonymous' );

		const subscriber = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriberPage = await subscriber.newPage();
		await submitLoginForm( subscriberPage, SUBSCRIBER, SUBSCRIBER_PASS );
		const probe = await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' );
		const nonce = ( ( await probe.json() ) as Probe ).nonce;
		expect( nonce, 'the subscriber has a REST nonce of their own' ).not.toBe( '' );
		await expectRefused( subscriber.request, nonce, [ 403 ], 'a subscriber with a valid nonce' );

		await expectRefused( page.request, '', [ 401 ], 'the administrator without a nonce' );
		await expectRefused( page.request, 'not-a-nonce', [ 403 ], 'the administrator with a wrong nonce' );

		await visitor.close();
		await subscriber.close();
		expect( ourOptions(), 'no option of ours changed' ).toEqual( before );
	} );

	test( 'the settings form refuses visitors, subscribers and a missing or wrong nonce, and nothing changes', async ( { page, browser, baseURL } ) => {
		const before = ourOptions();
		const visitor = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		await expectSettingsRefused( visitor.request, '', 'anonymous' );

		const subscriber = await browser.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const subscriberPage = await subscriber.newPage();
		await submitLoginForm( subscriberPage, SUBSCRIBER, SUBSCRIBER_PASS );
		const probe = await subscriber.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=perfsm_settings' );
		const nonce = ( ( await probe.json() ) as Probe ).nonce;
		expect( nonce, 'the subscriber has a settings nonce of their own' ).not.toBe( '' );
		await expectSettingsRefused( subscriber.request, nonce, 'a subscriber with a valid nonce' );

		await expectSettingsRefused( page.request, '', 'the administrator without a nonce' );
		await expectSettingsRefused( page.request, 'not-a-nonce', 'the administrator with a wrong nonce' );

		await visitor.close();
		await subscriber.close();
		expect( ourOptions(), 'no option of ours changed' ).toEqual( before );
	} );
} );

/** Post the settings form; a refusal is never the redirect that follows a save. */
async function expectSettingsRefused( request: APIRequestContext, nonce: string, who: string ): Promise< void > {
	const response = await request.post( '/wp-admin/admin-post.php', {
		form: { action: 'perfsm_settings', _wpnonce: nonce, admin_bar_link: '1' },
		maxRedirects: 0,
	} );
	expect( response.headers().location ?? '', `the settings form as ${ who } is not saved` ).not.toContain( 'perfsm_saved' );
	if ( who !== 'anonymous' ) {
		expect( response.status(), `the settings form as ${ who }` ).toBe( 403 );
	}
}

async function expectRefused( request: APIRequestContext, nonce: string, statuses: number[], who: string ): Promise< void > {
	for ( const call of CALLS ) {
		const response = await request.fetch( `/?rest_route=${ NS }${ call.route }`, {
			method: call.method,
			headers: nonce ? { 'X-WP-Nonce': nonce } : {},
			data: call.body,
		} );
		expect( statuses, `${ call.method } ${ call.route } as ${ who }` ).toContain( response.status() );
	}
}

/** Our options and their values, to show a refused request changed nothing. */
function ourOptions(): string {
	return wpCli( `option list --search='perfsm_*' --format=json` );
}
