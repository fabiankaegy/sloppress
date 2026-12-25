#!/usr/bin/env node

/**
 * Prints the files of one part of the end-to-end tests of core or Gutenberg, so that parts can run at the same time
 * and take about as long: `e2e-part.js core 1/18`
 *
 * Playwright can do that too, but only counts the tests, and some take ten times as long as others. The length of a
 * file says more. Only the slowest files take much longer than that, so their time is in this list. A time that is not
 * right anymore only makes one part longer than another.
 */

const fs = require( 'fs' );
const path = require( 'path' );

const SUITES = {
	core: {
		folder: 'tests/e2e',
		// Seconds in CI.
		slow: {
			'pattern-library.test.js': 268,
			'admin-app-layout-shift.test.js': 147,
			'editor-canvas.test.js': 132,
			'admin-app-changes.test.js': 107,
			'pattern-options-slots.test.js': 97,
			'media-new-client-side-upload.test.js': 85,
			'admin-app-screens.test.js': 80,
		},
		secondsPerLine: 0.1,
	},
	gutenberg: {
		folder: 'gutenberg/test/e2e',
		slow: {
			'editor/various/block-notes.spec.js': 338,
			'editor/blocks/list.spec.js': 337,
			'editor/blocks/navigation.spec.js': 313,
			'editor/various/copy-cut-paste.spec.js': 249,
			'editor/various/multi-block-selection.spec.js': 240,
			'editor/various/writing-flow.spec.js': 200,
			'editor/various/client-side-media-processing.spec.js': 196,
			'editor/various/rich-text.spec.js': 182,
			'editor/various/block-bindings/custom-sources.spec.js': 167,
			'editor/blocks/links.spec.js': 154,
			'editor/various/patterns.spec.js': 152,
			'editor/various/block-notes-floating.spec.js': 150,
			'editor/various/autosave-failure-notice.spec.js': 150,
			'editor/various/autocomplete-and-mentions.spec.js': 136,
			'editor/blocks/image.spec.js': 130,
			'site-editor/user-global-styles-revisions.spec.js': 123,
			'editor/blocks/navigation-list-view.spec.js': 116,
			'editor/various/block-transform.spec.ts': 115,
			'editor/various/revisions.spec.js': 113,
			'editor/various/splitting-merging.spec.js': 111,
			'editor/various/undo.spec.js': 110,
			'editor/various/list-view.spec.js': 107,
			'editor/blocks/buttons.spec.js': 105,
			'editor/various/pattern-overrides.spec.js': 102,
			'editor/blocks/heading.spec.js': 96,
			'editor/various/inserting-blocks.spec.js': 91,
			'editor/various/change-detection.spec.js': 91,
		},
		secondsPerLine: 0.077,
	},
};

const suite = SUITES[ process.argv[ 2 ] ];
const [ part, total ] = ( process.argv[ 3 ] ?? '' ).split( '/' ).map( Number );
if ( ! suite || ! ( part >= 1 && part <= total ) ) {
	throw new Error( 'Which part? For example: e2e-part.js core 1/18' );
}

const folder = path.resolve( __dirname, '../..', suite.folder, 'specs' );
const files = fs
	.readdirSync( folder, { recursive: true } )
	.map( ( file ) => file.split( path.sep ).join( '/' ) )
	.filter( ( file ) => /\.(test|spec)\.[jt]s$/.test( file ) )
	.map( ( file ) => ( {
		file,
		time: suite.slow[ file ] ?? fs.readFileSync( path.join( folder, file ), 'utf8' ).split( '\n' ).length * suite.secondsPerLine,
	} ) )
	.sort( ( a, b ) => b.time - a.time || ( a.file < b.file ? -1 : 1 ) );

// Each file goes into the part that has the least so far, from the slowest to the fastest.
const parts = Array.from( { length: total }, () => ( { time: 0, files: [] } ) );
for ( const { file, time } of files ) {
	const shortest = parts.reduce( ( a, b ) => ( b.time < a.time ? b : a ) );
	shortest.time += time;
	shortest.files.push( `specs/${ file }` );
}
console.log( parts[ part - 1 ].files.join( '\n' ) );
