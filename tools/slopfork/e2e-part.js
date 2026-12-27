#!/usr/bin/env node

/**
 * Prints the files of one part of the end-to-end tests of core or Gutenberg, so that parts can run at the same time
 * and take about as long: `e2e-part.js core 1/30`, or only of some files: `e2e-part.js core 1/3 admin-budget.test.js …`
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
			'pattern-library.test.js': 153,
			'pattern-options-slots.test.js': 152,
			'admin-app-layout-shift.test.js': 145,
			'editor-canvas-themes.test.js': 140,
			'admin-app-styles.test.js': 112,
			'typing-during-save.test.js': 104,
			'media-new-client-side-upload.test.js': 102,
			'admin-app-screens.test.js': 101,
			'admin-app-changes.test.js': 100,
			'editor-canvas.test.js': 96,
			'block-markup-validate.test.js': 91,
			'editing-modes.test.js': 89,
			'media-picker.test.js': 87,
			'admin-app-tools.test.js': 84,
			'admin-app.test.js': 83,
			'block-markup.test.js': 79,
			'admin-app-navigation.test.js': 76,
			'admin-app-dashboard.test.js': 75,
			'command-palette.test.js': 73,
			'extending-the-editor.test.js': 68,
			'admin-app-post-boxes.test.js': 65,
			'admin-app-updates.test.js': 64,
			'pattern-library-site-editor.test.js': 63,
			'admin-app-patterns.test.js': 61,
			'admin-app-links.test.js': 61,
			'admin-app-templates.test.js': 59,
			'admin-notifications.test.js': 56,
			'media-modal-client-side-upload.test.js': 56,
			'media-library-client-side-upload.test.js': 55,
			'editor-document-header.test.js': 55,
			'admin-app-media.test.js': 54,
			'admin-app-revisions.test.js': 54,
			'synced-patterns.test.js': 52,
			'admin-app-directories.test.js': 51,
			'template-editor.test.js': 49,
			'admin-notifications-deck.test.js': 46,
			'admin-app-new-password.test.js': 46,
			'admin-app-post-rows.test.js': 45,
			'save-error.test.js': 43,
			'dashboard.test.js': 42,
			'list-of-items.test.js': 42,
			'mcp-conformance.test.js': 40,
			'admin-app-file-editors.test.js': 39,
			'content-blocks.test.js': 39,
			'admin-app-post-tables.test.js': 39,
			'admin-app-translations.test.js': 38,
			'admin-navigation.test.js': 38,
			'admin-app-style-order.test.js': 38,
			'login-methods.test.js': 37,
			'editor-first-frame.test.js': 36,
			'field-actions.test.js': 35,
			'admin-app-header-actions.test.js': 34,
			'admin-budget.test.js': 33,
			'admin-app-list-and-form.test.js': 32,
			'canvas-marks.test.js': 32,
			'admin-app-split.test.js': 32,
			'block-states.test.js': 31,
			'admin-app-site-editor.test.js': 30,
			'admin-app-extensions.test.js': 30,
			'admin-app-post-form.test.js': 29,
			'matching-styles.test.js': 28,
			'block-markup-update.test.js': 28,
		},
		secondsPerLine: 0.08,
	},
	gutenberg: {
		folder: 'gutenberg/test/e2e',
		slow: {
			'editor/various/block-notes.spec.js': 372,
			'editor/blocks/list.spec.js': 325,
			'editor/blocks/navigation.spec.js': 271,
			'editor/various/copy-cut-paste.spec.js': 208,
			'editor/various/writing-flow.spec.js': 201,
			'editor/various/block-bindings/custom-sources.spec.js': 195,
			'editor/various/multi-block-selection.spec.js': 193,
			'editor/various/client-side-media-processing.spec.js': 162,
			'editor/various/rich-text.spec.js': 160,
			'editor/blocks/image.spec.js': 147,
			'editor/various/block-notes-floating.spec.js': 144,
			'editor/various/list-view.spec.js': 141,
			'editor/various/patterns.spec.js': 140,
			'editor/various/autocomplete-and-mentions.spec.js': 136,
			'editor/various/autosave-failure-notice.spec.js': 121,
			'editor/blocks/links.spec.js': 119,
			'editor/various/inserting-blocks.spec.js': 118,
			'site-editor/user-global-styles-revisions.spec.js': 109,
			'editor/blocks/navigation-list-view.spec.js': 107,
			'editor/blocks/buttons.spec.js': 106,
			'editor/various/pattern-overrides.spec.js': 100,
			'editor/various/draggable-blocks.spec.js': 98,
			'editor/various/undo.spec.js': 97,
			'editor/blocks/query.spec.js': 94,
			'editor/blocks/comments.spec.js': 92,
			'editor/blocks/heading.spec.js': 90,
			'editor/various/splitting-merging.spec.js': 88,
			'editor/various/revisions.spec.js': 87,
			'editor/various/block-transform.spec.ts': 86,
			'editor/various/change-detection.spec.js': 84,
			'site-editor/font-library.spec.js': 81,
			'site-editor/page-list.spec.js': 75,
			'widgets/customizing-widgets.spec.js': 75,
			'editor/plugins/post-type-locking.spec.js': 71,
			'editor/blocks/tabs.spec.js': 71,
			'editor/blocks/search.spec.js': 70,
			'editor/blocks/quote.spec.js': 67,
			'editor/various/block-bindings/post-meta.spec.js': 66,
			'editor/blocks/gallery.spec.js': 65,
			'editor/blocks/navigation-frontend-interactivity.spec.js': 64,
			'editor/various/taxonomies.spec.js': 63,
			'editor/various/autosave.spec.js': 61,
			'site-editor/template-part.spec.js': 60,
			'site-editor/site-editor-inserter.spec.js': 59,
			'editor/various/content-only-lock.spec.js': 59,
			'editor/blocks/fit-text.spec.js': 58,
			'editor/various/block-template-lock.spec.js': 56,
			'editor/blocks/columns.spec.js': 54,
			'editor/various/navigable-toolbar.spec.js': 53,
			'editor/blocks/navigation-colors.spec.js': 53,
			'editor/various/block-context-menu.spec.ts': 50,
			'editor/various/post-summary/post-summary.spec.js': 50,
			'editor/various/post-content-focus-mode.spec.js': 50,
			'editor/various/footnotes.spec.js': 47,
			'editor/blocks/cover.spec.js': 47,
			'editor/plugins/server-side-rendered-block.spec.js': 46,
			'editor/various/block-grouping.spec.js': 45,
			'widgets/editing-widgets.spec.js': 45,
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
	throw new Error( 'Which part? For example: e2e-part.js core 1/30' );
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
