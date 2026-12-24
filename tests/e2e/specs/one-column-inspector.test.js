/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

const HEADING =
	'<!-- wp:heading {"fontSize":"large"} --><h2 class="wp-block-heading has-large-font-size">Heading</h2><!-- /wp:heading -->';
const PARAGRAPH = '<!-- wp:paragraph --><p>Paragraph</p><!-- /wp:paragraph -->';

const settings = ( page ) => page.getByRole( 'region', { name: 'Editor settings' } );
const getSection = ( page, name ) =>
	settings( page ).getByRole( 'heading', { name: new RegExp( `^${ name }` ) } ).getByRole( 'button' );

/**
 * Chooses a setting in the search.
 *
 * @param {import('@playwright/test').Page} page  The page.
 * @param {string}                          query What to search for.
 */
async function find( page, query ) {
	await settings( page ).getByRole( 'button', { name: 'Find a setting' } ).click();
	await expect( page.getByRole( 'combobox', { name: 'Find a setting' } ) ).toBeFocused();
	await page.keyboard.type( query );
	await page.getByRole( 'option', { name: new RegExp( query, 'i' ) } ).first().click();
}

test.describe( 'Settings of a block in one column', () => {
	test.beforeEach( async ( { admin, editor, page } ) => {
		await admin.createNewPost();
		await page.evaluate( () => {
			const { set } = window.wp.data.dispatch( 'core/preferences' );
			set( 'core', 'inspectorSections', {} );
			set( 'core', 'oneColumnInspector', true );
		} );
		await editor.setContent( HEADING + PARAGRAPH );
		await editor.openDocumentSettingsSidebar();
	} );

	test.afterEach( async ( { requestUtils } ) => {
		// The editor saves preferences too late, after the page has closed.
		await requestUtils.resetPreferences();
	} );

	test( 'should show everything below each other, and remember what is open', async ( { editor, page } ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		await expect( getSection( page, 'Typography' ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( getSection( page, 'Dimensions' ) ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( settings( page ).getByRole( 'tab', { name: 'Styles' } ) ).toBeHidden();

		// A section that would be empty shows all it has.
		await getSection( page, 'Dimensions' ).click();
		await expect( settings( page ).getByText( 'Padding', { exact: true } ) ).toBeVisible();
		await getSection( page, 'Typography' ).click();
		await expect( getSection( page, 'Typography' ) ).toHaveText( /Large$/ );

		// The toolbar of the paragraph is above the heading.
		const [ heading, paragraph ] = await page.evaluate( () =>
			window.wp.data.select( 'core/block-editor' ).getBlockOrder()
		);
		const select = ( clientId ) =>
			page.evaluate( ( id ) => window.wp.data.dispatch( 'core/block-editor' ).selectBlock( id ), clientId );
		await select( paragraph );
		await expect( getSection( page, 'Typography' ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await select( heading );
		await expect( getSection( page, 'Typography' ) ).toHaveAttribute( 'aria-expanded', 'false' );
		await expect( getSection( page, 'Dimensions' ) ).toHaveAttribute( 'aria-expanded', 'true' );
	} );

	test( 'should start with what the block is for, and fold away what is rare', async ( { editor, page } ) => {
		const group = ( attributes, id = '' ) =>
			`<!-- wp:group ${ JSON.stringify( attributes ) } --><div${ id } class="wp-block-group">${ PARAGRAPH }</div><!-- /wp:group -->`;
		await editor.setContent( group( {} ) + group( { anchor: 'visit' }, ' id="visit"' ) );
		const select = ( index ) =>
			page.evaluate( ( position ) => {
				const id = window.wp.data.select( 'core/block-editor' ).getBlockOrder()[ position ];
				window.wp.data.dispatch( 'core/block-editor' ).selectBlock( id );
			}, index );
		const getNames = () =>
			settings( page )
				.locator( '[data-section]' )
				.evaluateAll( ( sections ) => sections.map( ( { dataset } ) => dataset.section ) );
		const more = settings( page ).getByRole( 'button', { name: /^More/ } );

		await select( 0 );
		await expect( more ).toContainText( 'Advanced' );
		await expect( getSection( page, 'Dimensions' ) ).toHaveAttribute( 'aria-expanded', 'false' );
		const names = await getNames();
		expect( names.indexOf( 'dimensions' ) ).toBeLessThan( names.indexOf( 'typography' ) );
		expect( names ).not.toContain( 'advanced' );
		await more.click();
		await expect( getSection( page, 'Advanced' ) ).toBeVisible();
		await more.click();
		await expect( getSection( page, 'Advanced' ) ).toBeHidden();

		// What has a value is not folded away.
		await select( 1 );
		await expect( getSection( page, 'Advanced' ) ).toBeVisible();
	} );

	test( 'should open the content of a pattern, and not its design', async ( { editor, page } ) => {
		await editor.setContent(
			`<!-- wp:group {"metadata":{"patternName":"test/card","name":"Card"}} --><div class="wp-block-group">${ PARAGRAPH }<!-- wp:image --><figure class="wp-block-image"><img src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" alt=""/></figure><!-- /wp:image --></div><!-- /wp:group -->`
		);
		await page.evaluate( () => {
			const { getBlocks } = window.wp.data.select( 'core/block-editor' );
			const [ , image ] = getBlocks()[ 0 ].innerBlocks;
			window.wp.data.dispatch( 'core/block-editor' ).selectBlock( image.clientId );
		} );
		await expect( getSection( page, 'Content' ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( getSection( page, 'Media' ) ).toHaveAttribute( 'aria-expanded', 'true' );
		await expect( getSection( page, 'Typography' ) ).toHaveAttribute( 'aria-expanded', 'false' );
	} );

	test( 'should say where a value comes from, and go back one step', async ( { editor, page } ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		const mark = settings( page ).getByRole( 'button', { name: 'Size is set on this block' } );
		await mark.click();
		await expect( page.getByRole( 'listitem' ).filter( { hasText: 'This block' } ) ).toContainText( 'Large' );
		await page.getByRole( 'button', { name: /^Reset/ } ).last().click();
		await expect( mark ).toBeHidden();
		expect( ( await editor.getBlocks() )[ 0 ].attributes.fontSize ).toBeUndefined();
	} );

	test( 'should find settings that are not in view', async ( { editor, page } ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		await expect( settings( page ).getByLabel( 'HTML anchor' ) ).toBeHidden();
		await find( page, 'anchor' );
		await expect( settings( page ).getByLabel( 'HTML anchor' ) ).toBeFocused();
		await page.keyboard.type( 'visit' );
		expect( ( await editor.getBlocks() )[ 0 ].attributes.anchor ).toBe( 'visit' );

		await find( page, 'letter spacing' );
		await expect( settings( page ).getByLabel( 'Letter spacing' ).first() ).toBeFocused();
	} );

	test( 'should change blocks of different types together', async ( { editor, page } ) => {
		await editor.canvas.getByText( 'Heading' ).click();
		await page.keyboard.press( 'Home' );
		await page.evaluate( () => {
			const [ first, second ] = window.wp.data.select( 'core/block-editor' ).getBlockOrder();
			window.wp.data.dispatch( 'core/block-editor' ).multiSelect( first, second );
		} );
		// Only what both have.
		await expect( getSection( page, 'Typography' ) ).toBeVisible();
		await expect( getSection( page, 'Styles' ) ).toBeHidden();
		await settings( page ).getByRole( 'button', { name: 'Size Mixed' } ).click();
		await page.getByRole( 'menuitem', { name: 'Large' } ).click();
		const getAttributes = async () => ( await editor.getBlocks() ).map( ( { attributes } ) => attributes );
		expect( ( await getAttributes() ).map( ( { fontSize } ) => fontSize ) ).toEqual( [ 'large', 'large' ] );
		await find( page, 'letter spacing' );
		await page.keyboard.type( '2' );
		expect( ( await getAttributes() ).map( ( { style } ) => style?.typography.letterSpacing ) ).toEqual( [
			'2px',
			'2px',
		] );
	} );

	test( 'should have the panels of plugins', async ( { editor, page } ) => {
		await page.evaluate( () => {
			const { blockEditor, components, element, hooks } = window.wp;
			const { createElement: el, Fragment } = element;
			hooks.addFilter( 'editor.BlockEdit', 'test/panel', ( BlockEdit ) => ( props ) =>
				el(
					Fragment,
					null,
					el( BlockEdit, props ),
					el(
						blockEditor.InspectorControls,
						null,
						el(
							components.PanelBody,
							{ title: 'Campaign', initialOpen: false },
							el( components.TextControl, {
								label: 'Tracking code',
								value: props.attributes.anchor ?? '',
								onChange: ( anchor ) => props.setAttributes( { anchor } ),
							} )
						)
					)
				)
			);
		} );
		await editor.canvas.getByText( 'Paragraph' ).click();
		await expect( getSection( page, 'Campaign' ) ).toHaveAttribute( 'aria-expanded', 'false' );
		await find( page, 'tracking' );
		await expect( settings( page ).getByLabel( 'Tracking code' ) ).toBeFocused();
		await page.keyboard.type( 'spring' );
		expect( ( await editor.getBlocks() )[ 1 ].attributes.anchor ).toBe( 'spring' );
	} );
} );
