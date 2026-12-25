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
			'pattern-library.test.js': 216,
			'editor-canvas.test.js': 213,
			'admin-app-layout-shift.test.js': 157,
			'admin-app-styles.test.js': 137,
			'admin-app-screens.test.js': 132,
			'block-markup-validate.test.js': 116,
			'pattern-options-slots.test.js': 111,
			'admin-app-tools.test.js': 108,
			'admin-app-changes.test.js': 92,
			'command-palette.test.js': 90,
			'block-markup.test.js': 88,
			'admin-app-navigation.test.js': 84,
			'editing-modes.test.js': 82,
			'admin-app-dashboard.test.js': 81,
			'admin-notifications.test.js': 79,
			'media-library-client-side-upload.test.js': 78,
			'editor-first-frame.test.js': 78,
			'admin-app-templates.test.js': 76,
			'admin-app-post-rows.test.js': 75,
			'editor-document-header.test.js': 75,
			'admin-app-post-boxes.test.js': 74,
			'media-new-client-side-upload.test.js': 74,
			'media-picker.test.js': 73,
			'admin-app-links.test.js': 72,
			'admin-app-media.test.js': 68,
			'synced-patterns.test.js': 66,
			'admin-app-updates.test.js': 64,
			'admin-app.test.js': 63,
		},
		secondsPerLine: 0.1,
	},
	gutenberg: {
		folder: 'gutenberg/test/e2e',
		slow: {
			'editor/various/block-notes.spec.js': 315,
			'editor/blocks/navigation.spec.js': 254,
			'editor/blocks/list.spec.js': 241,
			'editor/various/client-side-media-processing.spec.js': 196,
			'editor/various/multi-block-selection.spec.js': 185,
			'editor/various/writing-flow.spec.js': 182,
			'editor/various/copy-cut-paste.spec.js': 172,
			'editor/various/block-notes-floating.spec.js': 149,
			'editor/various/rich-text.spec.js': 140,
			'site-editor/user-global-styles-revisions.spec.js': 140,
			'editor/various/block-bindings/custom-sources.spec.js': 138,
			'editor/blocks/heading.spec.js': 128,
			'editor/blocks/image.spec.js': 126,
			'editor/various/list-view.spec.js': 124,
			'editor/various/autosave-failure-notice.spec.js': 119,
			'editor/blocks/links.spec.js': 115,
			'editor/various/patterns.spec.js': 112,
			'editor/various/inserting-blocks.spec.js': 107,
			'editor/blocks/buttons.spec.js': 102,
			'editor/various/draggable-blocks.spec.js': 93,
			'editor/various/autocomplete-and-mentions.spec.js': 91,
			'editor/blocks/navigation-list-view.spec.js': 88,
			'editor/various/pattern-overrides.spec.js': 86,
			'editor/blocks/comments.spec.js': 86,
			'editor/various/revisions.spec.js': 85,
		},
		secondsPerLine: 0.069,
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
