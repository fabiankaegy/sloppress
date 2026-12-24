import {
	afterEach,
	beforeAll,
	beforeEach,
	describe,
	expect,
	it,
	vi,
} from 'vitest';
import { store as blockEditorStore } from '@wordpress/block-editor';
import { registerCoreBlocks } from '@wordpress/block-library';
import { createBlock, parse } from '@wordpress/blocks';
import { store as coreStore } from '@wordpress/core-data';
import { dispatch, select } from '@wordpress/data';
import { registerFormatType } from '@wordpress/rich-text';
import {
	getContentChecks,
	registerContentCheck,
	unregisterContentCheck,
} from '../registry';
import { findProblems } from '../use-content-problems';

const getProblems = () => findProblems( select, getContentChecks() );
const getMessages = () => getProblems().map( ( { message } ) => message );

function setContent( ...blocks: ReturnType< typeof createBlock >[] ) {
	dispatch( blockEditorStore ).resetBlocks( blocks );
}

function receive( kind: string, name: string, records: any[], query: any ) {
	dispatch( coreStore ).receiveEntityRecords( kind, name, records, query );
	( dispatch( coreStore ) as any ).finishResolution( 'getEntityRecords', [
		kind,
		name,
		query,
	] );
}

beforeAll( () => {
	registerCoreBlocks();
	registerFormatType( 'core/link', {
		title: 'Link',
		tagName: 'a',
		className: null,
		attributes: { url: 'href', type: 'data-type', id: 'data-id' },
		edit: () => null,
	} as any );
	( dispatch( coreStore ) as any ).addEntities( [
		{ kind: 'postType', name: 'post', baseURL: '/wp/v2/posts' },
	] );
} );

describe( 'images', () => {
	const image = ( attributes: Record< string, unknown > ) =>
		createBlock( 'core/image', attributes );
	const url = 'https://example.com/harbour.jpg';

	it.each( [
		[
			'without a file',
			{},
			[ 'This image is empty, so visitors don’t see it.' ],
		],
		[ 'that is uploading', { blob: 'blob:1' }, [] ],
		[
			'without alternative text',
			{ url },
			[ 'harbour.jpg has no alternative text.' ],
		],
		[ 'with alternative text', { url, alt: 'The harbour' }, [] ],
		[ 'that is decorative', { url, alt: '', isDecorative: true }, [] ],
		[
			'with text from a field',
			{
				url,
				metadata: { bindings: { alt: { source: 'core/post-meta' } } },
			},
			[],
		],
		[
			'that instances of a pattern fill',
			{
				metadata: {
					bindings: {
						__default: { source: 'core/pattern-overrides' },
					},
				},
			},
			[],
		],
	] )( 'checks one %s', ( _, attributes, messages ) => {
		setContent( image( attributes ) );
		expect( getMessages() ).toEqual( messages );
	} );

	it( 'can be marked as decorative', () => {
		setContent( image( { url } ) );
		const [ { actions, clientId } ] = getProblems();
		const block = select( blockEditorStore ).getBlock( clientId )!;
		dispatch( blockEditorStore ).updateBlockAttributes(
			clientId,
			actions![ 0 ].callback!( block, { select, dispatch } )!
		);
		expect( getMessages() ).toEqual( [] );
	} );
} );

describe( 'buttons', () => {
	it.each( [
		[
			'without a link',
			{ text: 'Buy' },
			[ 'The button “Buy” has no link.' ],
		],
		[ 'without a text', {}, [] ],
		[ 'with a link', { text: 'Buy', url: 'https://example.com' }, [] ],
		[ 'that is not a link', { text: 'Buy', tagName: 'button' }, [] ],
	] )( 'checks one %s', ( _, attributes, messages ) => {
		setContent(
			createBlock( 'core/buttons', {}, [
				createBlock( 'core/button', attributes ),
			] )
		);
		expect( getMessages() ).toEqual( messages );
	} );
} );

describe( 'links', () => {
	const link = ( id: number, text: string ) =>
		`<a href="https://example.com/?p=${ id }" data-type="post" data-id="${ id }">${ text }</a>`;

	beforeEach( () => {
		receive( 'root', 'postType', [ { slug: 'post', name: 'Posts' } ], {
			per_page: -1,
		} );
		receive(
			'root',
			'status',
			[
				{ slug: 'publish', public: true, private: false },
				{ slug: 'private', public: false, private: true },
				{ slug: 'draft', public: false, private: false },
				{ slug: 'trash', public: false, private: false },
			],
			{ per_page: -1 }
		);
		receive(
			'postType',
			'post',
			[
				{
					id: 7,
					status: 'draft',
					title: { rendered: 'Prices &amp; more' },
				},
				{ id: 9, status: 'trash', title: { rendered: 'Old' } },
			],
			{
				include: [ 7, 8, 9 ],
				per_page: 100,
				status: [ 'draft', 'trash' ],
				_fields: 'id,status,title',
			}
		);
	} );

	it( 'finds those to a draft and to the trash, and can remove them', () => {
		setContent(
			...parse(
				`<!-- wp:paragraph --><p>See ${ link( 7, '<strong>our</strong> prices' ) }, ${ link( 8, 'more' ) } and ${ link( 9, 'old ones' ) }.</p><!-- /wp:paragraph -->`
			)
		);
		const problems = getProblems();
		expect( problems.map( ( { message } ) => message ) ).toEqual( [
			'This link doesn’t work for visitors until “Prices & more” is published.',
			'This link doesn’t work, because “Old” is in the trash.',
		] );
		expect( problems[ 0 ].range ).toEqual( {
			attributeKey: 'content',
			start: 4,
			end: 14,
		} );
		expect( problems[ 0 ].actions![ 0 ].href ).toContain( 'post=7' );

		const { actions, clientId } = problems[ 0 ];
		const { getBlock } = select( blockEditorStore );
		const content = String(
			actions![ 1 ].callback!( getBlock( clientId )!, {
				select,
				dispatch,
			} )!.content
		);
		expect( content ).toContain( 'See <strong>our</strong> prices, <a' );
		expect( content ).toContain( 'data-id="9"' );
	} );
} );

describe( 'registerContentCheck', () => {
	afterEach( () => {
		unregisterContentCheck( 'test/check' );
	} );

	it( 'runs for the blocks it names', () => {
		const check = vi.fn( () => ( { message: 'Long' } ) );
		registerContentCheck( 'test/check', {
			blockTypes: [ 'core/heading' ],
			check,
		} );
		setContent(
			createBlock( 'core/paragraph' ),
			createBlock( 'core/heading' )
		);
		expect( getMessages() ).toEqual( [ 'Long' ] );
		expect( check ).toHaveBeenCalledTimes( 1 );
	} );

	it( 'only runs again for a block that changed', () => {
		const check = vi.fn( ( { attributes } ) => ( {
			message: String( attributes.content ),
		} ) );
		registerContentCheck( 'test/check', { check } );
		const blocks = [ 'One', 'Two' ].map( ( content ) =>
			createBlock( 'core/paragraph', { content } )
		);
		setContent( ...blocks );
		const [ first ] = getProblems();
		dispatch( blockEditorStore ).updateBlockAttributes(
			blocks[ 1 ].clientId,
			{ content: 'Three' }
		);
		const problems = getProblems();
		expect( problems.map( ( { message } ) => message ) ).toEqual( [
			'One',
			'Three',
		] );
		expect( problems[ 0 ] ).toBe( first );
		expect( check ).toHaveBeenCalledTimes( 3 );
	} );

	it( 'runs again when something changed that it read', () => {
		const block = createBlock( 'core/paragraph' );
		const other = createBlock( 'core/spacer', { height: '1px' } );
		const check = vi.fn( ( _, checkSelect ) => ( {
			message: checkSelect( blockEditorStore ).getBlockAttributes(
				other.clientId
			).height,
		} ) );
		registerContentCheck( 'test/check', {
			blockTypes: [ 'core/paragraph' ],
			check,
		} );
		setContent( block, other );
		expect( getMessages() ).toEqual( [ '1px' ] );
		dispatch( blockEditorStore ).selectBlock( other.clientId );
		getMessages();
		expect( check ).toHaveBeenCalledTimes( 1 );
		dispatch( blockEditorStore ).updateBlockAttributes( other.clientId, {
			height: '2px',
		} );
		expect( getMessages() ).toEqual( [ '2px' ] );
		expect( check ).toHaveBeenCalledTimes( 2 );
	} );

	it( 'does not run a check again that failed', () => {
		const check = vi.fn( () => {
			throw new Error( 'Broken' );
		} );
		registerContentCheck( 'test/check', { check } );
		setContent(
			createBlock( 'core/paragraph' ),
			createBlock( 'core/image' )
		);
		expect( getMessages() ).toHaveLength( 1 );
		getMessages();
		expect( check ).toHaveBeenCalledTimes( 1 );
		expect( console ).toHaveErrored();
	} );

	it( 'can replace and remove a check of WordPress', () => {
		const checks = getContentChecks();
		const original = checks.find(
			( { name } ) => name === 'core/image-alt'
		)!;
		registerContentCheck( 'core/image-alt', { check: () => false } );
		expect( getContentChecks() ).toHaveLength( checks.length );
		unregisterContentCheck( 'core/image-alt' );
		expect( getContentChecks() ).toHaveLength( checks.length - 1 );
		registerContentCheck( original.name, original );
	} );
} );
