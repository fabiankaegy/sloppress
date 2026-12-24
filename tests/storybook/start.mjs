/** Starts Storybook for a project, and opens its stories in a browser. */

import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { readdirSync, rmSync } from 'node:fs';
import { createRequire } from 'node:module';
import { homedir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath( new URL( '../..', import.meta.url ) );
const { chromium } = createRequire( `${ root }gutenberg/storybook/package.json` )( 'playwright' );
const { findPort } = createRequire( import.meta.url )( '../../tools/slopfork/storybook/port.js' );

/** Removes a copy of a project, and its database. */
export function removeProject( project ) {
	rmSync( project, { recursive: true, force: true } );
	const cache = path.join( process.env.XDG_CACHE_HOME ?? path.join( homedir(), '.cache' ), 'wordpress-storybook' );
	readdirSync( cache )
		.filter( ( name ) => name.startsWith( `${ path.basename( project ) }-` ) )
		.forEach( ( name ) => rmSync( path.join( cache, name ), { recursive: true, force: true } ) );
}

export async function startStorybook( project ) {
	const port = await findPort();
	const url = `http://localhost:${ port }`;
	const child = spawn( process.execPath, [ `${ root }tools/slopfork/storybook/cli.js`, 'dev', '-p', port, '--ci' ], { cwd: project, stdio: [ 'ignore', 'pipe', 'pipe' ] } );
	let output = '';
	child.stdout.on( 'data', ( part ) => ( output += part ) );
	child.stderr.on( 'data', ( part ) => ( output += part ) );
	const getEntries = async () => Object.values( ( await ( await fetch( `${ url }/index.json` ) ).json() ).entries ?? {} ).filter( ( { type } ) => type === 'story' );
	for ( let attempt = 0; ! ( await fetch( `${ url }/index.json` ).then( ( { ok } ) => ok, () => false ) ); attempt++ ) {
		assert.ok( attempt < 300 && child.exitCode === null, `Storybook does not start:\n${ output }` );
		await new Promise( ( resolve ) => setTimeout( resolve, 200 ) );
	}
	const browser = await chromium.launch();

	const openPage = async ( id, globals = '' ) => {
		const page = await browser.newPage();
		await page.goto( `${ url }/iframe.html?id=${ id }&globals=${ globals }` );
		return page;
	};

	/** Opens a story with everything around it. */
	const openStorybook = async ( id, prepare = () => {} ) => {
		const page = await browser.newPage();
		await prepare( page );
		await page.goto( `${ url }/?path=/story/${ id }` );
		return page;
	};

	/** Opens a story, with the site and the editor next to each other. */
	const open = async ( id, globals = '' ) => {
		const page = await openPage( id, `view:both${ globals }` );
		const site = page.frameLocator( 'iframe[title="Site"][data-ready]' );
		const editor = page.frameLocator( 'iframe[title="Editor"]' ).frameLocator( 'iframe[name="editor-canvas"]' );
		await page.locator( '[data-differences]' ).waitFor();
		/** Waits until the comparison has a result, because it runs again whenever something moves. */
		const expectDifferences = async ( expected ) => {
			let found;
			for ( let attempt = 0; attempt < 40; attempt++ ) {
				found = JSON.parse( await page.locator( '[data-differences]' ).getAttribute( 'data-differences' ) ).map( ( { property, reason } ) => ( reason ? `${ property }: ${ reason }` : property ) );
				if ( JSON.stringify( found ) === JSON.stringify( expected ) ) {
					return;
				}
				await page.waitForTimeout( 200 );
			}
			assert.deepEqual( found, expected );
		};
		return { page, site, editor, expectDifferences };
	};

	return {
		url,
		getEntries,
		open,
		openPage,
		openStorybook,
		stop: async () => {
			await browser.close();
			child.kill();
		},
	};
}
