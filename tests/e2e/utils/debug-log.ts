import { execFileSync } from 'node:child_process';

// wp-content/debug.log of the site under test, read and cleared through wp-env's tests-cli
// container, or directly when the tests run inside the site's own container (bin/check sets
// PERFSM_WP_ROOT to the WordPress folder).
const PLUGIN_PATH = 'plugins/performant-script-manager/';

export function testsCli( script: string ): string {
	const options = { encoding: 'utf8', stdio: [ 'ignore', 'pipe', 'ignore' ] } as const;
	const root = process.env.PERFSM_WP_ROOT;
	if ( root ) {
		return execFileSync( 'sh', [ '-c', script ], { ...options, cwd: root } );
	}
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'sh', '-c', script ], options );
}

export function clearDebugLog(): void {
	testsCli( ': > wp-content/debug.log' );
}

/** Test-only switch: a deliberate PHP notice from our plugin's folder (tests/e2e/fixtures/deliberate-notice.php). */
export function deliberateNotice( on: boolean ): void {
	testsCli(
		on
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-script-manager/tests/e2e/fixtures/deliberate-notice-loader.php wp-content/mu-plugins/perfsm-deliberate-notice.php'
			: 'rm -f wp-content/mu-plugins/perfsm-deliberate-notice.php'
	);
}

export function readDebugLog(): string {
	return testsCli( 'cat wp-content/debug.log 2>/dev/null || true' );
}

/**
 * Lines that are ours: anything mentioning our plugin's files, and any fatal error.
 * Core and other plugins may log deprecations on trunk or new PHP versions; those aren't ours to fix.
 */
export function ourLogLines( log: string ): string[] {
	return log
		.split( '\n' )
		.filter( ( line ) => line.includes( PLUGIN_PATH ) || /PHP Fatal error/.test( line ) );
}

/**
 * Test-only performance harness (tests/e2e/fixtures/perf-mu-plugin.php, QUALITY §5): `on` copies it into
 * the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function perfHarness( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-script-manager/tests/e2e/fixtures/perf-mu-plugin.php wp-content/mu-plugins/perfsm-perf.php && rm -f wp-content/perfsm-perf.json'
			: 'rm -f wp-content/mu-plugins/perfsm-perf.php wp-content/perfsm-perf.json'
	);
}

/** The harness's samples so far, keyed by request URI, then emptied. */
export function perfSamples(): Record< string, { queries: number; query_ms: number; memory: number; total_ms: number }[] > {
	const json = testsCli( 'cat wp-content/perfsm-perf.json 2>/dev/null || true; rm -f wp-content/perfsm-perf.json' );
	return json.trim() ? JSON.parse( json ) : {};
}

/**
 * Test-only outbound request logger (tests/e2e/fixtures/outbound-logger.php, QUALITY §3): `on` copies it
 * into the tests site's mu-plugins with an empty log, `off` removes it and its log.
 */
export function outboundLogger( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-script-manager/tests/e2e/fixtures/outbound-logger.php wp-content/mu-plugins/perfsm-outbound.php && rm -f wp-content/perfsm-outbound.jsonl'
			: 'rm -f wp-content/mu-plugins/perfsm-outbound.php wp-content/perfsm-outbound.jsonl'
	);
}

export type OutboundRequest = { url: string; loopback: boolean; callers: string[] };

/** The requests the logger has seen so far, then emptied. */
export function outboundRequests(): OutboundRequest[] {
	const lines = testsCli( 'cat wp-content/perfsm-outbound.jsonl 2>/dev/null || true; rm -f wp-content/perfsm-outbound.jsonl' );
	return lines.split( '\n' ).filter( ( line ) => line.trim() ).map( ( line ) => JSON.parse( line ) as OutboundRequest );
}

/** Run every cron event that is due, as WP-Cron would. */
export function runDueCron(): void {
	testsCli( 'wp cron event run --due-now' );
}

/** Each autoloaded option's size in bytes (name and value), keyed by name. */
export function autoloadedOptions(): Record< string, number > {
	return JSON.parse(
		testsCli( `wp eval '$sizes = array(); foreach ( wp_load_alloptions() as $name => $value ) { $sizes[ $name ] = strlen( $name ) + strlen( (string) $value ); } echo wp_json_encode( $sizes );'` )
	);
}

/** Delete our options (perfsm_*), so the next activation starts as a first one. */
export function forgetOurOptions(): void {
	testsCli( `wp option list --search='perfsm_*' --field=option_name | xargs -r -n1 wp option delete` );
}

/**
 * WP-CLI on the site under test, for a command the spec builds from its own constants (never from
 * test input). A failing command returns what it printed to stdout, so the spec can decide.
 */
export function wpCli( command: string ): string {
	return testsCli( `wp ${ command } || true` );
}

/**
 * Test-only security probe (tests/e2e/fixtures/security-probe.php, #42): `on` copies it into the tests
 * site's mu-plugins, `off` removes it.
 */
export function securityProbe( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-script-manager/tests/e2e/fixtures/security-probe.php wp-content/mu-plugins/perfsm-security-probe.php'
			: 'rm -f wp-content/mu-plugins/perfsm-security-probe.php'
	);
}

/**
 * Test-only plugin with known assets (tests/e2e/fixtures/panel-assets.*, #30): `on` copies it into its
 * own plugin folder and activates it, `off` deactivates and removes it.
 */
export function panelFixture( action: 'on' | 'off' ): void {
	testsCli(
		action === 'on'
			? 'mkdir -p wp-content/plugins/perfsm-panel-fixture && cp wp-content/plugins/performant-script-manager/tests/e2e/fixtures/panel-assets.* wp-content/plugins/perfsm-panel-fixture/ && mv wp-content/plugins/perfsm-panel-fixture/panel-assets.php wp-content/plugins/perfsm-panel-fixture/perfsm-panel-fixture.php && wp plugin activate perfsm-panel-fixture'
			: 'wp plugin deactivate perfsm-panel-fixture; rm -rf wp-content/plugins/perfsm-panel-fixture'
	);
}
