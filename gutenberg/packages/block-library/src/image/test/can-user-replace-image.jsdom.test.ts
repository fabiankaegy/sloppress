import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import { canUserReplaceImage } from '../utils';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

type Args = { key?: string; property?: string };

// Only what is stored can be edited, and not an address that belongs to it.
const isReference = ( { property }: Args = {} ) =>
	/(^|\.)url$/.test( property ?? '' );

describe( 'canUserReplaceImage', () => {
	beforeAll( () => {
		registerBlockBindingsSource( {
			name: 'test/fields',
			label: 'Fields',
			setValues: () => {},
			canUserEditValue: ( { args }: { args?: Args } ) =>
				args?.key !== 'closed' && ! isReference( args ),
		} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
	} );
	afterAll( () => unregisterBlockBindingsSource( 'test/fields' ) );

	it.each( [
		[ 'a field', { key: 'a', property: 'url' }, { key: 'a' }, true ],
		[
			'an image in a group',
			{ key: 'a', property: 'photo.url' },
			{ key: 'a', property: 'photo' },
			true,
		],
		[
			'an image in an item',
			{ property: 'photo.url' },
			{ property: 'photo' },
			true,
		],
		[ 'an item that is an image', { property: 'url' }, undefined, true ],
		[ 'an address without an image', { key: 'a' }, undefined, true ],
		[
			'another image of the group',
			{ key: 'a', property: 'photo.url' },
			{ key: 'a', property: 'logo' },
			false,
		],
		[ 'another field', { key: 'a', property: 'url' }, { key: 'b' }, false ],
		[
			'a field that the user may not edit',
			{ key: 'closed', property: 'url' },
			{ key: 'closed' },
			false,
		],
	] )( 'checks %s', ( _, url, id, expected ) => {
		const source = 'test/fields';
		expect(
			canUserReplaceImage(
				() => {},
				{},
				{ url: { source, args: url }, id: { source, args: id } }
			)
		).toBe( expected );
	} );

	it( 'needs the ID to be connected too', () => {
		expect(
			canUserReplaceImage(
				() => {},
				{},
				{
					url: { source: 'test/fields', args: { property: 'url' } },
				}
			)
		).toBe( false );
	} );
} );
