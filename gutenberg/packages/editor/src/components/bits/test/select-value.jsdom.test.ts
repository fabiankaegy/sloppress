import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import type { SelectFunction } from '@wordpress/data';
import {
	selectBitContent,
	selectBitValue,
	selectFallback,
} from '../select-value';
import { parseBit } from '../utils';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const settings = { link: { label: 'Link', type: 'boolean', default: false } };
const post = { title: 'Tom &amp; Jo', author: 1, meta: { price: '<b>5</b>' } };
const context = { postId: 1, postType: 'post' };

function createSelect( selectors: Record< string, unknown > = {} ) {
	return ( () => ( {
		getCurrentPostId: () => 1,
		getEditedEntityRecord: () => post,
		getUser: () => ( { name: 'Ana <3' } ),
		getServerValue: () => '<em onclick="x">12 °C</em>',
		...selectors,
	} ) ) as unknown as SelectFunction;
}

const toObject = ( value: string, attributes: Record< string, string > ) => ( {
	type: 'core/bit',
	attributes: {},
	unregisteredAttributes: { value, ...attributes },
} );
const title = toObject( 'core/post-data', { 'data-field': 'title' } );
const linkedAuthor = toObject( 'core/post-data', {
	'data-field': 'author',
	'data-link': 'true',
} );

describe( 'values of bits', () => {
	beforeEach( () => {
		const register = ( name: string, fields: unknown[] ) =>
			registerBlockBindingsSource( {
				name,
				label: name,
				usesContext: [ 'postId', 'postType' ],
				fields,
			} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
		register( 'core/post-data', [
			{
				label: 'Title',
				type: 'string',
				args: { field: 'title' },
				settings,
			},
			{
				label: 'Author',
				type: 'string',
				args: { field: 'author' },
				settings,
			},
		] );
		register( 'test/weather', [
			{ label: 'Weather', type: 'string', args: {}, settings: {} },
		] );
	} );

	afterEach( () => {
		unregisterBlockBindingsSource( 'core/post-data' );
		unregisterBlockBindingsSource( 'test/weather' );
	} );

	it( 'shows the edited value', () => {
		const select = createSelect();
		expect( selectBitContent( select, title, context ) ).toBe(
			'Tom &amp; Jo'
		);
		expect( selectBitContent( select, linkedAuthor, context ) ).toBe(
			'<a>Ana &lt;3</a>'
		);
	} );

	it( 'shows the name of the field without a post, and for an empty value', () => {
		const label = '<span class="wp-bit__label">Title</span>';
		expect( selectBitContent( createSelect(), title, {} ) ).toBe( label );
		const select = createSelect( {
			getEditedEntityRecord: () => ( { title: '' } ),
		} );
		expect( selectBitContent( select, title, context ) ).toBe( label );
	} );

	it( 'shows the saved text while it loads, and without the source', () => {
		const select = createSelect( { getUser: () => undefined } );
		expect(
			selectBitContent( select, linkedAuthor, context )
		).toBeUndefined();
		expect(
			selectBitContent( select, toObject( 'gone/x', {} ), context )
		).toBeUndefined();
	} );

	it( 'asks the server for the value of another source', () => {
		const getServerValue = vi.fn( () => '<em onclick="x">12 °C</em>' );
		const bit = parseBit( toObject( 'test/weather', {} ) )!;
		expect(
			selectBitValue( createSelect( { getServerValue } ), bit, {
				...context,
				queryId: 3,
			} )
		).toBe( '<em>12 °C</em>' );
		expect( getServerValue ).toHaveBeenCalledWith(
			JSON.stringify( {
				name: 'test/weather',
				attributes: {},
				block_context: context,
			} ),
			undefined
		);
	} );

	it( 'does not ask the server when the field has its value', () => {
		registerBlockBindingsSource( {
			name: 'test/facts',
			label: 'Facts',
			fields: [
				{
					label: 'Phone',
					type: 'string',
					args: { key: 'phone' },
					settings: {},
					value: 'Tom &amp; Jo',
				},
			],
		} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
		const getServerValue = vi.fn();
		const bit = parseBit(
			toObject( 'test/facts', { 'data-key': 'phone' } )
		)!;
		expect(
			selectBitValue( createSelect( { getServerValue } ), bit, {} )
		).toBe( 'Tom &amp; Jo' );
		expect( getServerValue ).not.toHaveBeenCalled();
		unregisterBlockBindingsSource( 'test/facts' );
	} );

	it( 'saves the value only for the current post', () => {
		const select = createSelect();
		const bit = parseBit( title )!;
		expect( selectFallback( select, bit, context ) ).toBe( 'Tom & Jo' );
		expect( selectFallback( select, bit, { ...context, postId: 2 } ) ).toBe(
			'Title'
		);
		expect(
			selectFallback( select, bit, { ...context, queryId: 1 } )
		).toBe( 'Title' );
		expect( selectFallback( select, bit, {} ) ).toBe( 'Title' );
	} );
} );
