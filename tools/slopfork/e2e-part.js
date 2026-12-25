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
			'editor/blocks/list.spec.js': 359,
			'editor/blocks/navigation.spec.js': 322,
			'editor/various/block-notes.spec.js': 285,
			'editor/various/copy-cut-paste.spec.js': 255,
			'editor/various/writing-flow.spec.js': 230,
			'editor/various/block-notes-floating.spec.js': 197,
			'editor/various/multi-block-selection.spec.js': 185,
			'editor/blocks/links.spec.js': 171,
			'editor/various/patterns.spec.js': 156,
			'editor/various/block-bindings/custom-sources.spec.js': 144,
			'editor/various/client-side-media-processing.spec.js': 139,
			'editor/blocks/image.spec.js': 130,
			'editor/various/autocomplete-and-mentions.spec.js': 128,
			'editor/various/revisions.spec.js': 120,
			'editor/various/autosave-failure-notice.spec.js': 119,
			'editor/various/rich-text.spec.js': 119,
			'editor/various/draggable-blocks.spec.js': 115,
			'editor/blocks/navigation-list-view.spec.js': 114,
			'editor/blocks/heading.spec.js': 110,
			'editor/various/splitting-merging.spec.js': 107,
			'site-editor/font-library.spec.js': 106,
			'site-editor/user-global-styles-revisions.spec.js': 106,
			'editor/various/list-view.spec.js': 103,
			'editor/various/change-detection.spec.js': 94,
			'editor/various/inserting-blocks.spec.js': 93,
			'editor/blocks/buttons.spec.js': 89,
		},
		secondsPerLine: 0.075,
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
