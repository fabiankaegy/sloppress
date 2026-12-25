/**
 * Checks that the tests reach the sites that `site.sh` made for this run, and
 * then runs Gutenberg's own setup, which deletes all posts and pages.
 */

import type { FullConfig } from '@playwright/test';
import upstreamSetup from '../../../gutenberg/test/e2e/config/global-setup';

async function requireOwnSite( url: string ) {
	const response = await fetch( `${ url }/e2e-run.txt`, {
		redirect: 'manual',
	} );
	const run = response.status === 200 ? await response.text() : '';
	if ( ! run || run.trim() !== process.env.E2E_RUN ) {
		throw new Error(
			`${ url } is not a site of this run (status ${ response.status }). Nothing was changed there. Set PORT to a free port.`
		);
	}
}

export default async function globalSetup( config: FullConfig ) {
	await Promise.all(
		process.env.WP_BASE_URLS!.split( ',' ).map( requireOwnSite )
	);
	await upstreamSetup( config );
}
