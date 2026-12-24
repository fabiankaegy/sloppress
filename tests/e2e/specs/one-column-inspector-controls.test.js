/**
 * External dependencies
 */
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * One column shows the settings of a block without tabs. This test selects every core block, reads
 * the names of all settings in the tabs and in the menus of their panels, and then looks for each of
 * them in the column, with all sections open.
 */

const FIXTURES = join( __dirname, '../../../gutenberg/test/integration/fixtures/blocks' );

// Content of older versions, and what is not a block of today.
const LEFT_OUT = /missing|freeform|invalid|deprecated|serialized/;

// Blocks with hardly any settings.
const WITHOUT_SETTINGS = [
	'core/block',
	'core/html',
	'core/missing',
	'core/more',
	'core/nextpage',
	'core/shortcode',
	'core/slot',
	'core/template-part',
];

// Runs in the browser, because it needs thousands of small steps.
async function compareInspectors( [ part, parts ] ) {
	const { data } = window.wp;
	const { getBlockEditingMode, getBlockName, getBlockParents, getClientIdsWithDescendants } =
		data.select( 'core/block-editor' );
	const setPreference = ( name, value ) => data.dispatch( 'core/preferences' ).set( 'core', name, value );

	const wait = ( time = 0 ) => new Promise( ( resolve ) => setTimeout( resolve, time ) );
	async function until( callback, tries = 100 ) {
		for ( let i = 0; i < tries; i++ ) {
			const result = callback();
			if ( result ) {
				return result;
			}
			await wait( 10 );
		}
	}
	const getText = ( element ) => element?.textContent.trim() ?? '';
	const getInspector = () => document.querySelector( '.block-editor-block-inspector' );

	// Waits until the inspector does not change anymore, for a few frames.
	async function settle() {
		let previous;
		let stable = 0;
		await until( () => {
			const current = getInspector()?.innerHTML.length;
			stable = current === previous ? stable + 1 : 0;
			previous = current;
			return stable > 6;
		}, 300 );
	}

	async function select( clientId ) {
		data.dispatch( 'core/block-editor' ).clearSelectedBlock();
		await until( () => ! document.querySelector( '.block-editor-block-card' ) );
		data.dispatch( 'core/block-editor' ).selectBlock( clientId );
		await until( () => document.querySelector( '.block-editor-block-card' ) );
		// Nearly every block has this panel, or tabs. The block renders its controls after the inspector,
		// which can take a while when it is far away from what is in view.
		await until(
			() => getInspector()?.querySelector(
					'.block-editor-block-inspector__advanced, .block-editor-inspector-fold, [role="tab"]'
				),
			600
		);
		await settle();
	}

	// The names of all controls that are on the page.
	function readNames( container ) {
		const names = new Set();
		container
			.querySelectorAll(
				'label, legend, .components-base-control__label, input[aria-label], select[aria-label], button'
			)
			.forEach( ( element ) => {
				// What one column leaves out, because the toolbar has it.
				if ( element.closest( '.block-editor-block-variation-transforms, .block-editor-block-card' ) ) {
					return;
				}
				const name = element.getAttribute( 'aria-label' ) || getText( element );
				if ( name ) {
					names.add( name );
				}
			} );
		return names;
	}

	async function readPanels( names ) {
		for ( const toggle of getInspector().querySelectorAll(
			'.components-panel__body-toggle[aria-expanded="false"]'
		) ) {
			toggle.click();
		}
		await settle();
		readNames( getInspector() ).forEach( ( name ) => names.add( name ) );
		// The menus of the panels have the settings that are not in view.
		for ( const menu of getInspector().querySelectorAll(
			'[data-wp-component="ToolsPanelHeader"] .components-dropdown-menu__toggle'
		) ) {
			names.delete( menu.getAttribute( 'aria-label' ) );
			menu.click();
			const items = await until( () => {
				const found = document.querySelectorAll(
					'.components-dropdown-menu__menu .components-menu-item__item'
				);
				return found.length && Array.from( found );
			} );
			items?.map( getText ).forEach( ( name ) => names.add( name ) );
			menu.click();
			await until( () => ! document.querySelector( '.components-dropdown-menu__menu' ) );
		}
	}

	const blocks = {};
	const clientIds = getClientIdsWithDescendants()
		.map( ( clientId ) => [ clientId, getBlockParents( clientId ).length ] )
		.sort( ( [ , a ], [ , b ] ) => a - b );
	for ( const [ clientId ] of clientIds ) {
		const name = getBlockName( clientId );
		if ( name.startsWith( 'core/' ) && getBlockEditingMode( clientId ) !== 'disabled' ) {
			blocks[ name ] ??= clientId;
		}
	}
	const own = Object.entries( blocks ).filter( ( entry, index ) => index % parts === part );

	const result = {};
	setPreference( 'oneColumnInspector', false );
	await wait( 100 );
	for ( const [ name, clientId ] of own ) {
		await select( clientId );
		const names = new Set();
		result[ name ] = { names: [], lost: [] };
		// Some blocks have no settings where they are.
		if ( ! getInspector() ) {
			continue;
		}
		const tabs = getInspector().querySelectorAll( '[role="tab"]' );
		if ( ! tabs.length ) {
			await readPanels( names );
		}
		for ( const { id } of tabs ) {
			document.getElementById( id ).click();
			await settle();
			await readPanels( names );
		}
		tabs.forEach( ( tab ) => names.delete( tab.getAttribute( 'aria-label' ) || getText( tab ) ) );
		names.delete( 'Reset all' );
		names.delete( 'Loading…' );
		result[ name ].names = Array.from( names );
	}

	setPreference( 'inspectorSections', {} );
	setPreference( 'oneColumnInspector', true );
	await wait( 100 );
	for ( const [ name, clientId ] of own ) {
		if ( ! result[ name ].names.length ) {
			continue;
		}
		await select( clientId );
		if ( ! getInspector()?.querySelector( '.block-editor-one-column-inspector' ) ) {
			result[ name ].lost.push( 'The column is missing.' );
			continue;
		}
		// Everything open, with all settings.
		await until( () => {
			const toggle = document.querySelector(
				'.block-editor-one-column-inspector :is(.block-editor-inspector-section__toggle, .components-panel__body-toggle)[aria-expanded="false"]'
			);
			toggle?.click();
			return ! toggle;
		} );
		await settle();
		document
			.querySelectorAll( '.block-editor-inspector-section__footer button:not(.block-editor-inspector-section__reset)' )
			.forEach( ( button ) => button.click() );
		await settle();
		const found = readNames( getInspector() );
		document
			.querySelectorAll( '.block-editor-one-column-inspector [data-setting]' )
			.forEach( ( { dataset } ) => found.add( dataset.setting ) );
		result[ name ].lost = result[ name ].names.filter( ( control ) => ! found.has( control ) );
	}
	return result;
}

const PARTS = 4;

test.describe( 'Settings of blocks in one column', () => {
	test.afterEach( async ( { page } ) => {
		await page.evaluate( () => {
			const { set } = window.wp.data.dispatch( 'core/preferences' );
			set( 'core', 'oneColumnInspector', false );
			set( 'core', 'inspectorSections', {} );
		} );
	} );

	for ( let part = 0; part < PARTS; part++ ) {
		test( `should have everything that the tabs have (${ part + 1 } of ${ PARTS })`, async ( {
			admin,
			editor,
			page,
		} ) => {
			test.slow();
			const content = readdirSync( FIXTURES )
				.filter( ( file ) => /^core__.+\.html$/.test( file ) && ! LEFT_OUT.test( file ) )
				.map( ( file ) => readFileSync( join( FIXTURES, file ), 'utf8' ) )
				.join( '\n' );
			await admin.createNewPost();
			await editor.setContent( content );
			await editor.openDocumentSettingsSidebar();
			await expect( editor.canvas.locator( '[data-type="core/video"]' ).first() ).toBeVisible( { timeout: 30_000 } );

			const result = await page.evaluate( compareInspectors, [ part, PARTS ] );
			// Every block has more than this, unless the test did not wait for its panels.
			expect(
				Object.keys( result ).filter(
					( name ) => result[ name ].names.length < 4 && ! WITHOUT_SETTINGS.includes( name )
				)
			).toEqual( [] );
			expect(
				Object.entries( result ).flatMap( ( [ name, { lost } ] ) => lost.map( ( control ) => `${ name }: ${ control }` ) )
			).toEqual( [] );
		} );
	}
} );
