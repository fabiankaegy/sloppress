/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

/*
 * The server creates block markup with PHP that is compiled from the JavaScript in
 * gutenberg/. These tests compare it with the JavaScript that runs in the editor.
 */

const label = 'Q&A: <strong>bold</strong> &lt;b&gt; 2 > 1&nbsp;"quotes" it\'s – 日本語 🎉';
const text = `${ label }<br><a href="https://example.org/?a=1&amp;b=2">link</a>`;
const paragraph = { name: 'core/paragraph', attributes: { content: text } };

// Attributes that belong to the block itself. Each block also gets the ones of its block supports, below.
const BLOCKS = {
	'core/paragraph': [
		{ content: text, dropCap: true },
		{ content: text, direction: 'rtl' },
		{ content: '' },
	],
	'core/heading': [ 1, 2, 3, 4, 5, 6 ].map( ( level ) => ( { content: text, level } ) ),
	'core/list': [
		{},
		{ ordered: true, start: 3, reversed: true, type: 'lower-roman' },
		{ ordered: true, type: 'decimal' },
	],
	'core/list-item': [ { content: text } ],
	'core/image': [
		{ url: 'https://example.org/a.jpg?a=1&b=2', alt: 'A "quoted" <alt> & more' },
		{ url: 'https://example.org/a.jpg', id: 7, sizeSlug: 'large', linkDestination: 'none', caption: text, title: 'Title' },
		{ url: 'https://example.org/a.jpg', width: '300px', height: 'auto', aspectRatio: '4/3', scale: 'cover', focalPoint: { x: 0.255, y: 0.5 } },
		{ url: 'https://example.org/a.jpg', href: 'https://example.org/', rel: 'nofollow', linkClass: 'one two', linkTarget: '_blank' },
		{ url: 'https://example.org/a.jpg', isDecorative: true, align: 'left' },
		{ url: 'https://example.org/a.jpg', metadata: { bindings: { __default: { source: 'core/pattern-overrides' } } } },
		{},
	],
	'core/buttons': [ {}, { layout: { type: 'flex', justifyContent: 'center' } } ],
	'core/button': [
		{ text: label, url: 'https://example.org/?a=1&b=2', linkTarget: '_blank', rel: 'noopener', title: 'Title' },
		{ text: label, tagName: 'button', type: 'submit', ariaLabel: 'Send' },
		{ text: label, style: { border: { radius: 0 }, dimensions: { width: '50%' } } },
	],
	'core/group': [ { tagName: 'section', layout: { type: 'constrained' } }, { layout: { type: 'grid', columnCount: 3 } } ],
	'core/columns': [ { verticalAlignment: 'center' }, { isStackedOnMobile: false } ],
	'core/column': [ { width: '33.333333333333336%', verticalAlignment: 'top' }, { width: '20rem' }, { width: '50' } ],
	'core/quote': [ { citation: text }, { textAlign: 'right' } ],
	'core/separator': [ { opacity: 'css' }, { tagName: 'div', className: 'is-style-dots' } ],
};

const INNER_BLOCKS = {
	'core/list': [
		{
			name: 'core/list-item',
			attributes: { content: 'One' },
			innerBlocks: [ { name: 'core/list', innerBlocks: [ { name: 'core/list-item', attributes: { content: 'Nested' } } ] } ],
		},
		{ name: 'core/list-item', attributes: { content: 'Two' } },
	],
	'core/buttons': [ { name: 'core/button', attributes: { text: 'One' } }, { name: 'core/button' } ],
	'core/group': [ paragraph, { name: 'core/separator' } ],
	'core/columns': [ { name: 'core/column', innerBlocks: [ paragraph ] }, { name: 'core/column' } ],
	'core/column': [ paragraph ],
	'core/quote': [ paragraph ],
};

// The server refuses blocks without their parent.
const PARENTS = {
	'core/list-item': 'core/list',
	'core/button': 'core/buttons',
	'core/column': 'core/columns',
};

// Attributes from block supports. Blocks without the support do not have the attribute.
const SUPPORTS = [
	{ align: 'wide' },
	{ anchor: 'my-anchor' },
	{ className: 'one  two' },
	{ ariaLabel: 'A "label"' },
	{ backgroundColor: 'accent-1' },
	{ textColor: 'accent2' },
	{ gradient: 'vividCyanBlueToVividPurple' },
	{ fontSize: 'x-large', fontFamily: 'fira-code' },
	{ borderColor: 'contrast' },
	{ textShadow: 'light' },
	{ fitText: true },
	{ lock: { move: true, remove: false }, metadata: { name: 'A -- "name" <b>' } },
	{ style: { color: { text: '#111111', background: '#eeeeee' }, elements: { link: { color: { text: 'var:preset|color|accent-1' } } } } },
	{ style: { color: { gradient: 'linear-gradient(135deg,rgb(6,147,227) 0%,rgb(155,81,224) 100%)' } } },
	{ style: { background: { backgroundImage: { url: 'https://example.org/ä b%20c.jpg' }, backgroundSize: 'cover' } } },
	{ style: { background: { gradient: 'var:preset|gradient|vivid-cyan-blue-to-vivid-purple', backgroundClip: 'text' } } },
	{ style: { border: { radius: '4px', width: '2px', style: 'dashed', color: '#ff0000' } } },
	{ style: { border: { radius: { topLeft: '1px', bottomRight: '2px' }, top: { color: 'var:preset|color|accent-1', width: '1px' }, left: { style: 'solid' } } } },
	{ style: { spacing: { padding: { top: '1rem', right: 'var:preset|spacing|40' }, margin: { top: '0', bottom: '10px' }, blockGap: '2em' } } },
	{ style: { spacing: { padding: '12px', margin: '1px' } } },
	{ style: { typography: { fontSize: '1.5rem', lineHeight: 1.4, letterSpacing: '2px', fontWeight: '700', fontStyle: 'italic', textTransform: 'uppercase', textDecoration: 'underline' } } },
	{ style: { typography: { textAlign: 'center', writingMode: 'vertical-rl', textColumns: '2', textIndent: '1em' } } },
	{ style: { dimensions: { minHeight: '50vh', minWidth: '10px', width: '50%', aspectRatio: '16/9' }, shadow: 'var:preset|shadow|natural' } },
	{ style: { transform: { rotate: '5deg', scale: '1.1', translate: '1px 2px' } } },
	{ style: { css: 'color: red; & a { color: blue; }' } },
	{ style: {} },
];

test.describe( 'Block markup from the server', () => {
	// The attributes above use design tokens of this theme.
	test.beforeAll( ( { requestUtils } ) => requestUtils.activateTheme( 'twentytwentyfive' ) );
	test.afterAll( ( { requestUtils } ) => requestUtils.activateTheme( 'twentytwentyone' ) );

	for ( const [ name, ownAttributes ] of Object.entries( BLOCKS ) ) {
		test( `${ name } matches the editor`, async ( { admin, editor, page, requestUtils } ) => {
			await admin.createNewPost();
			const { items } = await requestUtils.rest( {
				path: '/wp-abilities/v1/abilities/core/block-types-query/run',
				params: { 'input[where][names][0]': name },
			} );

			// Runs the same blocks through the JavaScript that saves them.
			const cases = await page.evaluate(
				async ( [ blockName, own, innerBlocks, supports, parent, styles ] ) => {
					const { createBlock, serialize } = window.wp.blocks;
					const create = ( block ) =>
						createBlock( block.name, block.attributes, ( block.innerBlocks ?? [] ).map( create ) );
					const blockType = await window.wp.apiFetch( { path: `/wp/v2/block-types/${ blockName }` } );
					const known = Object.keys( blockType.attributes );
					// The server refuses styles that the block does not support.
					const pick = ( style, prefix = '' ) =>
						Object.fromEntries(
							Object.entries( style ).flatMap( ( [ key, value ] ) => {
								const path = prefix + key;
								if ( path === 'elements' || styles.includes( path ) ) {
									return [ [ key, value ] ];
								}
								const isParent = styles.some( ( supported ) => supported.startsWith( `${ path }.` ) );
								const parts = isParent ? pick( value, `${ path }.` ) : {};
								return Object.keys( parts ).length ? [ [ key, parts ] ] : [];
							} )
						);
					const shared = supports
						.filter( ( attributes ) => Object.keys( attributes ).every( ( key ) => known.includes( key ) ) )
						.map( ( attributes ) => ( attributes.style ? { style: pick( attributes.style ) } : attributes ) );
					const everything = Object.assign( {}, ...shared, {
						style: Object.assign( {}, ...shared.map( ( { style } ) => style ) ),
					} );
					return [
						...own,
						...shared.map( ( attributes ) => ( { ...own[ 0 ], ...attributes } ) ),
						{ ...own[ 0 ], ...everything },
					].map( ( attributes ) => {
						const child = { name: blockName, attributes, innerBlocks };
						const block = parent ? { name: parent, innerBlocks: [ child ] } : child;
						return { block, expected: serialize( [ create( block ) ] ) };
					} );
				},
				[ name, ownAttributes, INNER_BLOCKS[ name ] ?? [], SUPPORTS, PARENTS[ name ], items[ 0 ].style_properties ]
			);

			const { content } = await requestUtils.rest( {
				method: 'POST',
				path: '/wp-abilities/v1/abilities/core/block-markup-create/run',
				data: { input: { blocks: cases.map( ( { block } ) => block ) } },
			} );
			// Until the editor loads a new block, it leaves these two characters as they are.
			const unescape = ( html ) => html.replaceAll( '&gt;', '>' ).replaceAll( '&nbsp;', '\u00a0' );
			expect( unescape( content ) ).toBe( unescape( cases.map( ( { expected } ) => expected ).join( '\n\n' ) ) );

			// The content also loads as valid blocks, which stay the same when they are saved.
			await editor.setContent( content );
			const loaded = await page.evaluate( () => {
				const { getBlocks } = window.wp.data.select( 'core/block-editor' );
				const list = ( blocks ) => blocks.flatMap( ( block ) => [ block, ...list( block.innerBlocks ) ] );
				return {
					invalid: list( getBlocks() ).filter( ( { isValid } ) => ! isValid ).map( ( { originalContent } ) => originalContent ),
					saved: window.wp.blocks.serialize( getBlocks() ),
				};
			} );
			expect( loaded.invalid ).toEqual( [] );
			expect( loaded.saved ).toBe( content );
		} );
	}
} );
