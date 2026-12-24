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
 * The simpler block toolbar moves most controls somewhere else. This test selects every core
 * block, reads all controls of the usual toolbar and the items in their menus, and then looks
 * for each of them in the simpler one: in the toolbar, in its menus, or with the search of the
 * Options menu, by the name that people know.
 */

const FIXTURES = join( __dirname, '../../../gutenberg/test/integration/fixtures/blocks' );

// Content of older versions, and what is not a block of today.
const LEFT_OUT = /missing|freeform|invalid|deprecated|serialized/;

// Blocks without a toolbar, or only for the screen of widgets.
const NOT_COMPARED = [ 'core/freeform', 'core/legacy-widget', 'core/page-list-item', 'core/widget-group' ];

// Controls that have another name.
const RENAMED = {
	// The name of the block says it.
	Locked: '(locked)',
};

// Runs in the browser, because it needs thousands of small steps.
async function compareToolbars( [ part, parts, renamed ] ) {
	const { data } = window.wp;
	const {
		getBlockEditingMode,
		getBlockName,
		getBlockParents,
		getClientIdsWithDescendants,
		getSelectedBlockClientId,
	} = data.select( 'core/block-editor' );
	const setIsSimple = ( isSimple ) =>
		data.dispatch( 'core/preferences' ).set( 'core', 'simpleBlockToolbar', isSimple );

	const wait = ( time = 0 ) => new Promise( ( resolve ) => setTimeout( resolve, time ) );
	async function until( callback, tries = 60 ) {
		for ( let i = 0; i < tries; i++ ) {
			const result = callback();
			if ( result ) {
				return result;
			}
			await wait( 10 );
		}
	}
	const isVisible = ( element ) => element.checkVisibility( { visibilityProperty: true } );
	const getToolbar = () => document.querySelector( '[role="toolbar"][aria-label="Block tools"]' );
	const getButtons = () => Array.from( getToolbar()?.querySelectorAll( 'button' ) ?? [] ).filter( isVisible );
	// Without the description that some items have after their name.
	const getFirstText = ( element ) => {
		const texts = document.createTreeWalker( element, window.NodeFilter.SHOW_TEXT );
		while ( texts.nextNode() ) {
			if ( texts.currentNode.data.trim() ) {
				return texts.currentNode.data;
			}
		}
		return '';
	};
	const getName = ( element ) =>
		(
			element.getAttribute( 'aria-label' ) ||
			Array.from( element.querySelectorAll( '.components-menu-item__item' ) ).at( -1 )?.textContent ||
			getFirstText( element )
		).trim();
	const MENU_ITEMS = '.components-popover [role^="menuitem"], [role="menu"][data-open] [role^="menuitem"]';
	const getItems = () => Array.from( document.querySelectorAll( MENU_ITEMS ) ).filter( isVisible );

	async function select( clientId ) {
		data.dispatch( 'core/block-editor' ).clearSelectedBlock();
		await until( () => ! getToolbar() );
		data.dispatch( 'core/block-editor' ).selectBlock( clientId );
		// The controls of a block can take a moment.
		let previous = '';
		await until( () => {
			const current = getButtons().map( getName ).join();
			const isStable = current && current === previous;
			previous = current;
			return isStable;
		} );
		return getButtons();
	}

	// Opens the menu of a button, and returns the names in it.
	async function readMenu( button ) {
		if (
			! /true|menu/.test( button.getAttribute( 'aria-haspopup' ) ) ||
			button.disabled ||
			button.getAttribute( 'aria-disabled' ) === 'true'
		) {
			return [];
		}
		button.click();
		await until( () => getItems().length );
		const names = getItems().map( getName );
		if ( button.getAttribute( 'aria-expanded' ) === 'true' ) {
			button.click();
		}
		await until( () => ! getItems().length );
		return names;
	}

	// Blocks deep inside of others can be previews without a toolbar.
	const clientIds = getClientIdsWithDescendants()
		.map( ( clientId ) => [ clientId, getBlockParents( clientId ).length ] )
		.sort( ( [ , a ], [ , b ] ) => a - b );
	const blocks = {};
	for ( const [ clientId ] of clientIds ) {
		const name = getBlockName( clientId );
		if ( name.startsWith( 'core/' ) && getBlockEditingMode( clientId ) !== 'disabled' ) {
			blocks[ name ] ??= clientId;
		}
	}
	const names = window.wp.blocks
		.getBlockTypes()
		.map( ( { name } ) => name )
		.filter( ( name ) => name.startsWith( 'core/' ) );
	const own = names.filter( ( name, index ) => index % parts === part ).map( ( name ) => [ name, blocks[ name ] ] );

	// Everything in the usual toolbar.
	const controls = {};
	setIsSimple( false );
	await wait( 100 );
	for ( const [ name, clientId ] of own ) {
		controls[ name ] = [];
		for ( const button of clientId ? await select( clientId ) : [] ) {
			controls[ name ].push( { name: getName( button ), items: await readMenu( button ) } );
		}
	}

	const result = {};
	setIsSimple( true );
	await wait( 100 );
	for ( const [ name, clientId ] of own ) {
		if ( ! controls[ name ].length ) {
			result[ name ] = { usual: 0, simple: 0, lost: [] };
			continue;
		}
		const buttons = await select( clientId );
		const known = buttons.flatMap( ( button ) => [ getName( button ), getName( button ).split( ' (' )[ 0 ] ] );
		for ( const button of buttons ) {
			known.push( ...( await readMenu( button ) ) );
		}
		const options = buttons.find( ( button ) => getName( button ) === 'Options' );
		let input;
		if ( options ) {
			options.click();
			input = await until( () => document.querySelector( '[role="dialog"][aria-label="Options"] input' ) );
		}
		async function search( query ) {
			if ( ! input ) {
				return [];
			}
			Object.getOwnPropertyDescriptor( window.HTMLInputElement.prototype, 'value' ).set.call( input, query );
			input.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
			await wait();
			return Array.from(
				document.querySelectorAll( '[role="dialog"][aria-label="Options"] [role="option"]' ),
				( option ) => ( option.querySelector( 'span' ) ?? option ).firstChild.textContent
			);
		}
		async function exists( control ) {
			const wanted = ( renamed[ control ] ?? control ).toLowerCase();
			// "Align top" is "Top" below a heading, and "Align text: Left" is "Align text left".
			return (
				known.some(
					( item ) =>
						item && ( wanted.endsWith( item.toLowerCase() ) || item.toLowerCase().endsWith( wanted ) )
				) ||
				( await search( wanted ) ).some(
					( item ) =>
						item.replaceAll( ':', '' ).toLowerCase().endsWith( wanted ) ||
						wanted.endsWith( item.split( ': ' ).at( -1 ).toLowerCase() )
				)
			);
		}

		const lost = [];
		for ( const { name: control, items } of controls[ name ] ) {
			const missing = [];
			for ( const item of items ) {
				if ( ! ( await exists( item ) ) ) {
					missing.push( `${ control }: ${ item }` );
				}
			}
			lost.push( ...missing );
			// A menu is there when everything in it is.
			if ( ! items.length && ! ( await exists( control ) ) ) {
				lost.push( control );
			}
		}
		if ( getSelectedBlockClientId() !== clientId ) {
			lost.push( 'The selection changed.' );
		}
		options?.click();
		await until( () => ! document.querySelector( '[role="dialog"][aria-label="Options"]' ) );
		result[ name ] = { usual: controls[ name ].length, simple: buttons.length, lost };
	}
	return result;
}

const PARTS = 3;

test.describe( 'Controls of the simpler block toolbar', () => {
	test.afterEach( async ( { page } ) => {
		await page.evaluate( () =>
			window.wp.data.dispatch( 'core/preferences' ).set( 'core', 'simpleBlockToolbar', false )
		);
	} );

	for ( let part = 0; part < PARTS; part++ ) {
		test( `should have everything that the usual toolbar has (${ part + 1 } of ${ PARTS })`, async ( {
			admin,
			editor,
			page,
		}, testInfo ) => {
			test.slow();
			const content = readdirSync( FIXTURES )
				.filter( ( file ) => /^core__.+\.html$/.test( file ) && ! LEFT_OUT.test( file ) )
				.map( ( file ) => readFileSync( join( FIXTURES, file ), 'utf8' ) )
				.join( '\n' );
			await admin.createNewPost();
			await editor.setContent( content );
			await expect( editor.canvas.locator( '[data-type="core/video"]' ).first() ).toBeVisible( { timeout: 30_000 } );

			const result = await page.evaluate( compareToolbars, [ part, PARTS, RENAMED ] );
			await testInfo.attach( 'buttons.json', { body: JSON.stringify( result ) } );

			const notCompared = Object.keys( result ).filter( ( name ) => ! result[ name ].usual );
			expect( notCompared.filter( ( name ) => ! NOT_COMPARED.includes( name ) ) ).toEqual( [] );
			expect(
				Object.entries( result ).flatMap( ( [ name, { lost } ] ) => lost.map( ( control ) => `${ name }: ${ control }` ) )
			).toEqual( [] );
		} );
	}
} );
