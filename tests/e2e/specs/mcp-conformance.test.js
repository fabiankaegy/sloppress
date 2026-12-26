/**
 * External dependencies
 */
import { execFile } from 'node:child_process';
import { mkdtemp, readFile, rm } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

/**
 * Internal dependencies
 */
import { test, expect } from '../fixtures';

// The official tests of the protocol. A new version can have new tests, so someone has to look at what fails then.
const PACKAGE = '@modelcontextprotocol/conformance@0.2.0';
const ASSETS = resolve( 'tests/e2e/assets' );

// The tests of the extensions only run by name.
const SKILLS = [ 'directory', 'enumeration', 'manifest' ].map(
	( name ) => `sep-2640-skills-${ name }`
);
const TASKS = [
	'lifecycle',
	'capability-negotiation',
	'wire-fields',
	'request-state-removal',
	'mrtr-input',
	'request-headers',
	'dispatch-and-envelope',
	'required-task-error',
	'mrtr-composition',
].map( ( name ) => `tasks-${ name }` );

/**
 * Runs the tests against the site.
 *
 * @param {string}   baseURL Address of the site.
 * @param {string[]} args    Which ones.
 * @return {Promise<Object>} The exit code, and what they said.
 */
async function run( baseURL, args ) {
	const folder = await mkdtemp( join( tmpdir(), 'mcp-' ) );
	const url = `${ baseURL }/?rest_route=/wp/v2/mcp&mcp-conformance`;
	const command = [ '--yes', PACKAGE, 'server', '--url', url, ...args ];
	const result = await new Promise( ( done ) =>
		execFile(
			'npx',
			[ ...command, '--output-dir', folder ],
			{ maxBuffer: 2 ** 26 },
			( error, stdout, stderr ) =>
				done( { code: error?.code ?? 0, output: stdout + stderr } )
		)
	);
	await rm( folder, { recursive: true, force: true } );
	return result;
}

test.describe( 'The conformance tests of MCP', () => {
	test.beforeEach( async ( { muPlugin } ) => {
		test.setTimeout( 180_000 );
		await muPlugin.write(
			'mcp-conformance.php',
			await readFile( join( ASSETS, 'mcp-conformance.php' ), 'utf8' )
		);
	} );

	// Each version has its own list of what does not pass, with the reasons.
	for ( const version of [ '2026-07-28', '2025-11-25' ] ) {
		test( `find nothing new in version ${ version }`, async ( {
			baseURL,
		} ) => {
			const { code, output } = await run( baseURL, [
				'--spec-version',
				version,
				'--expected-failures',
				join( ASSETS, `mcp-conformance-${ version }.yml` ),
			] );
			// The end says what is new, or what passes now and has to leave the list.
			expect( code, output.slice( -4000 ) ).toBe( 0 );
			expect( output ).toMatch( /Total: \d{2,} passed/ );
		} );
	}

	test( 'find nothing wrong with the skills', async ( { baseURL } ) => {
		for ( const scenario of SKILLS ) {
			const { code, output } = await run( baseURL, [
				'--scenario',
				scenario,
			] );
			expect( code, output.slice( -4000 ) ).toBe( 0 );
		}
	} );

	test( 'find nothing new with the tasks', async ( { baseURL } ) => {
		const results = await Promise.all(
			TASKS.map( ( scenario ) =>
				run( baseURL, [
					'--scenario',
					scenario,
					'--expected-failures',
					join( ASSETS, 'mcp-conformance-tasks.yml' ),
				] )
			)
		);
		for ( const { code, output } of results ) {
			expect( code, output.slice( -4000 ) ).toBe( 0 );
		}
	} );
} );
