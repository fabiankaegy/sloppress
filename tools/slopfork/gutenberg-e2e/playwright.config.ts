/**
 * Gutenberg's own configuration, with sites of the fork and without the tests
 * in `known-failures.json`. Start it with `run.sh`.
 */

import path from 'path';
import upstream from '../../../gutenberg/test/e2e/playwright.config';
import knownFailures from './known-failures.json';

const artifacts = process.env.WP_ARTIFACTS_PATH!;

// An entry is a file, or a file and the titles of a test. Playwright compares
// with the same text.
const known = knownFailures.flatMap( ( { tests } ) =>
	tests.map(
		( test ) =>
			new RegExp( test.replace( /[.*+?^${}()|[\]\\]/g, '\\$&' ) )
	)
);

export default {
	...upstream,
	globalSetup: path.resolve( __dirname, 'global-setup.ts' ),
	testDir: path.resolve( __dirname, '../../../gutenberg/test/e2e/specs' ),
	reporter: process.env.CI ? [ [ 'github' ], [ 'list' ] ] : 'list',
	// Some tests end the process of the server that answers them.
	retries: 2,
	webServer: process.env.WP_BASE_URLS!.split( ',' ).map( ( url ) => ( {
		command: `"${ __dirname }/site.sh" "${ artifacts }" ${
			new URL( url ).port
		}`,
		url: `${ url }/wp-login.php`,
		timeout: 180_000,
		// The tests delete all content, so they only run on sites of their own.
		reuseExistingServer: false,
	} ) ),
	projects: upstream.projects!.map( ( project ) =>
		process.env.KNOWN_FAILURES === 'only'
			? { ...project, grep: known }
			: {
					...project,
					grepInvert: [ project.grepInvert as RegExp, ...known ],
			  }
	),
};
