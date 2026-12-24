import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import type { select as globalSelect } from '@wordpress/data';
import { bitLinks, getBitURL, parseBitURL } from '../links';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const url = 'https://example.com/tickets#wp-bit=core/post-meta&key=ticket_url';
const context = { postId: 1, postType: 'post' };

const createSelect = ( meta: Record< string, unknown > ) =>
	( () => ( {
		getEditedEntityRecord: () => ( { meta } ),
	} ) ) as unknown as typeof globalSelect;

describe( 'bits as the address of a link', () => {
	beforeEach( () => {
		registerBlockBindingsSource( {
			name: 'core/post-meta',
			label: 'Custom field',
			usesContext: [ 'postId', 'postType' ],
			fields: [
				{
					label: 'Tickets',
					type: 'url',
					args: { key: 'ticket_url' },
					settings: {},
				},
				{
					label: 'Price',
					type: 'string',
					args: { key: 'price' },
					settings: {},
				},
			],
		} );
	} );

	afterEach( () => {
		unregisterBlockBindingsSource( 'core/post-meta' );
	} );

	it( 'saves a bit in the fragment', () => {
		const bit = parseBitURL( url )!;
		expect( bit.args ).toEqual( { key: 'ticket_url' } );
		expect( getBitURL( bit, 'https://example.com/tickets#top' ) ).toBe(
			url
		);
		expect( getBitURL( bit, '' ) ).toBe(
			'#wp-bit=core/post-meta&key=ticket_url'
		);
	} );

	it( 'survives the encoding of the Navigation block', () => {
		expect( encodeURI( decodeURI( url ) ) ).toBe( url );
	} );

	it( 'ignores other URLs', () => {
		expect( parseBitURL( 'https://example.com/#wp-bits' ) ).toBeUndefined();
		expect( parseBitURL( '#wp-bit=gone/source' ) ).toBeUndefined();
	} );

	it( 'suggests only addresses', async () => {
		const suggestions = await bitLinks.getSuggestions( '', {
			isInitialSuggestions: true,
			context: { postType: 'post' },
		} );
		expect( suggestions ).toMatchObject( [
			{
				title: 'Tickets',
				url: '#wp-bit=core/post-meta&key=ticket_url',
				typeLabel: 'Custom field',
			},
		] );
	} );

	it( 'suggests nothing in a post until the writer searches', async () => {
		const search = ( text: string, isInitialSuggestions = false ) =>
			bitLinks.getSuggestions( text, {
				isInitialSuggestions,
				context: { ...context, postId: 2 },
			} );
		expect( await search( '', true ) ).toEqual( [] );
		expect( await search( 'weather' ) ).toEqual( [] );
		expect( await search( 'tick' ) ).toHaveLength( 1 );
	} );

	it( 'previews the current address', () => {
		const preview = ( ticketUrl: string, address = url ) =>
			bitLinks.selectPreview(
				createSelect( { ticket_url: ticketUrl } ),
				address,
				context
			);
		expect( preview( 'https://example.com/?a=1&b=2' ) ).toEqual( {
			title: 'Tickets',
			url: 'https://example.com/?a=1&b=2',
		} );

		expect( preview( 'javascript:alert(1)' ) ).toEqual( {
			title: 'Tickets',
			info: 'Custom field',
		} );
		expect( preview( '', 'https://example.com/' ) ).toBeUndefined();
	} );
} );
