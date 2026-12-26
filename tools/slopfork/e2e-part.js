#!/usr/bin/env node

/**
 * Prints the files of one part of the end-to-end tests of core or Gutenberg, so that parts can run at the same time
 * and take about as long: `e2e-part.js core 1/18`, or only of some files: `e2e-part.js core 1/3 admin-budget.test.js …`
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
			'editor-canvas.test.js': 273,
			'pattern-library.test.js': 264,
			'admin-app-layout-shift.test.js': 165,
			'pattern-options-slots.test.js': 149,
			'block-markup.test.js': 109,
			'admin-app-changes.test.js': 107,
			'admin-app-navigation.test.js': 104,
			'command-palette.test.js': 92,
			'admin-app-screens.test.js': 91,
			'media-new-client-side-upload.test.js': 88,
			'admin-app-styles.test.js': 87,
			'media-picker.test.js': 87,
			'block-markup-validate.test.js': 86,
			'admin-app-tools.test.js': 84,
			'admin-app-updates.test.js': 80,
			'admin-app.test.js': 74,
			'admin-app-post-boxes.test.js': 73,
			'admin-app-post-rows.test.js': 73,
			'editor-document-header.test.js': 71,
			'editing-modes.test.js': 71,
			'admin-app-dashboard.test.js': 69,
			'save-error.test.js': 64,
			'admin-app-directories.test.js': 63,
			'admin-app-links.test.js': 60,
		},
		secondsPerLine: 0.1,
	},
	gutenberg: {
		folder: 'gutenberg/test/e2e',
		slow: {
			'editor/blocks/list.spec.js': 340,
			'editor/various/block-notes.spec.js': 309,
			'editor/various/copy-cut-paste.spec.js': 231,
			'editor/blocks/navigation.spec.js': 226,
			'editor/various/multi-block-selection.spec.js': 184,
			'editor/various/writing-flow.spec.js': 157,
			'editor/various/block-bindings/custom-sources.spec.js': 153,
			'editor/blocks/image.spec.js': 145,
			'editor/various/client-side-media-processing.spec.js': 138,
			'editor/blocks/links.spec.js': 136,
			'editor/various/block-notes-floating.spec.js': 131,
			'editor/various/rich-text.spec.js': 127,
			'editor/various/patterns.spec.js': 125,
			'editor/various/list-view.spec.js': 124,
			'editor/various/autosave-failure-notice.spec.js': 120,
			'site-editor/user-global-styles-revisions.spec.js': 112,
			'editor/various/block-transform.spec.ts': 104,
			'editor/various/pattern-overrides.spec.js': 101,
			'editor/blocks/query.spec.js': 99,
			'editor/various/inserting-blocks.spec.js': 95,
			'editor/blocks/buttons.spec.js': 94,
			'editor/various/revisions.spec.js': 94,
			'editor/various/splitting-merging.spec.js': 93,
			'editor/various/undo.spec.js': 93,
			'editor/various/autocomplete-and-mentions.spec.js': 90,
			'editor/blocks/navigation-list-view.spec.js': 88,
			'editor/blocks/heading.spec.js': 84,
			'editor/blocks/comments.spec.js': 82,
			'site-editor/font-library.spec.js': 80,
			'editor/various/draggable-blocks.spec.js': 80,
			'editor/blocks/tabs.spec.js': 77,
			'editor/various/change-detection.spec.js': 76,
			'site-editor/page-list.spec.js': 74,
			'widgets/customizing-widgets.spec.js': 68,
			'editor/blocks/columns.spec.js': 67,
			'editor/plugins/post-type-locking.spec.js': 64,
		},
		secondsPerLine: 0.07,
	},
};

// These files have no test that runs, so they would make a part shorter than it looks.
const withoutTests = require( './gutenberg-e2e/known-failures.json' )
	.flatMap( ( { tests } ) => tests )
	.filter( ( test ) => /(\/|\.[jt]s)$/.test( test ) );

const suite = SUITES[ process.argv[ 2 ] ];
const [ part, total ] = ( process.argv[ 3 ] ?? '' ).split( '/' ).map( Number );
if ( ! suite || ! ( part >= 1 && part <= total ) ) {
	throw new Error( 'Which part? For example: e2e-part.js core 1/18' );
}
const only = process.argv.slice( 4 );

const folder = path.resolve( __dirname, '../..', suite.folder, 'specs' );
const files = fs
	.readdirSync( folder, { recursive: true } )
	.map( ( file ) => file.split( path.sep ).join( '/' ) )
	.filter( ( file ) => /\.(test|spec)\.[jt]s$/.test( file ) )
	.filter( ( file ) => suite !== SUITES.gutenberg || ! withoutTests.some( ( start ) => file.startsWith( start ) ) )
	.filter( ( file ) => ! only.length || only.includes( file ) )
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
// Without files, Playwright would run all of them.
if ( ! parts[ part - 1 ].files.length ) {
	throw new Error( `Part ${ part }/${ total } has no files.` );
}
console.log( parts[ part - 1 ].files.join( '\n' ) );
