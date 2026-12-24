import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import { lock } from '../../lock-unlock';
import postMeta from '../post-meta';
import type { MetaArgs } from '../meta-parts';
import type { BindingDispatch, BindingSelect } from '../types';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const attachment = { kind: 'postType', name: 'attachment' };
const part = ( key: string, property?: string, more = {} ) => ( {
	label: [ key, property ].filter( Boolean ).join( ' ' ),
	type: 'string',
	args: { key, ...( property && { property } ) },
	settings: {},
	post_types: [ 'event' ],
	...more,
} );
const fields = [
	part( 'photo', 'url', { type: 'url', entity: attachment } ),
	part( 'photo', 'alt', { entity: attachment } ),
	part( 'photo', undefined, { type: 'id' } ),
	part( 'venue', 'city' ),
	part( 'venue', 'zip' ),
	part( 'guests', 'name', { entity: { kind: 'root', name: 'user' } } ),
	part( 'guests', undefined, { type: 'raw' } ),
	part( 'format', 'label', {
		elements: [ { value: 'online', label: 'Online & live' } ],
	} ),
	part( 'format', undefined, { type: 'raw' } ),
	part( 'topics' ),
	part( 'hidden', 'name' ),
];
const meta = {
	photo: 7,
	venue: { city: 'Bern', zip: '3000' },
	guests: [ 1, 2, 3 ],
	format: 'online',
	topics: [ 'Food', 'Music' ],
};
const records: Record< string, unknown > = {
	7: { source_url: 'https://example.org/a.jpg', alt_text: 'A "red" <door>' },
	1: { name: 'Ana &amp; Jo' },
	2: { name: 'Ben' },
};
const context = { postType: 'event', postId: 1 };

const store = {
	getBlockName: () => 'test/block',
	getEditedEntityRecord: () => ( { meta } ),
	getEntityRecord: ( kind: string, name: string, id: number ) =>
		records[ id ],
	getEditorSettings: () => ( { enableCustomFields: false } ),
	canUser: () => true,
};
lock( store, {
	getRegisteredPostMeta: () =>
		Object.fromEntries(
			Object.entries( meta ).map( ( [ key, value ] ) => [
				key,
				{ type: Array.isArray( value ) ? 'array' : 'string' },
			] )
		),
} );
const select = ( () => store ) as unknown as BindingSelect;

const getContent = ( args: MetaArgs ) =>
	postMeta.getValues( { select, context, bindings: { content: { args } } } )
		.content;

function save(
	bindings: Parameters< typeof postMeta.setValues >[ 0 ][ 'bindings' ]
) {
	const editEntityRecord = vi.fn();
	postMeta.setValues( {
		select,
		dispatch: ( () => ( {
			editEntityRecord,
		} ) ) as unknown as BindingDispatch,
		context,
		bindings,
	} );
	return editEntityRecord.mock.calls.map( ( call ) => call[ 3 ].meta );
}

describe( 'parts of a field', () => {
	beforeEach( () => {
		registerBlockBindingsSource( {
			name: 'core/post-meta',
			label: 'Post Meta',
			usesContext: [ 'postId', 'postType' ],
			fields,
		} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
	} );

	afterEach( () => unregisterBlockBindingsSource( 'core/post-meta' ) );

	it.each( [
		[ 'a field of a group', { key: 'venue', property: 'city' }, 'Bern' ],
		[
			'the address of an image',
			{ key: 'photo', property: 'url' },
			'https://example.org/a.jpg',
		],
		[
			'an alternative text without HTML',
			{ key: 'photo', property: 'alt' },
			'A "red" <door>',
		],
		[
			'the names that are known',
			{ key: 'guests', property: 'name' },
			'Ana & Jo and Ben',
		],
		[
			'the label of an option',
			{ key: 'format', property: 'label' },
			'Online & live',
		],
		[ 'a list of texts', { key: 'topics' }, 'Food and Music' ],
		[ 'nothing for a group', { key: 'venue' }, undefined ],
		[
			'nothing for an unknown part',
			{ key: 'venue', property: 'x' },
			undefined,
		],
	] )( 'shows %s', ( name, args, expected ) => {
		expect( getContent( args ) ).toBe( expected );
	} );

	it( 'shows the name of a part where there is no post', () => {
		const { content } = postMeta.getValues( {
			select,
			context: { postType: 'event' },
			bindings: { content: { args: { key: 'venue', property: 'city' } } },
		} );
		expect( content ).toBe( 'venue city' );
	} );

	it( 'keeps the rest of a group when one field changes', () => {
		expect(
			save( {
				content: {
					args: { key: 'venue', property: 'city' },
					newValue: 'Basel',
				},
			} )
		).toEqual( [ { venue: { city: 'Basel', zip: '3000' } } ] );
	} );

	it( 'stores the ID of a new image, and not its address', () => {
		expect(
			save( {
				url: {
					args: { key: 'photo', property: 'url' },
					newValue: 'https://example.org/b.jpg',
				},
				id: { args: { key: 'photo' }, newValue: 8 },
			} )
		).toEqual( [ { photo: 8 } ] );
		expect(
			save( {
				alt: { args: { key: 'photo', property: 'alt' }, newValue: 'B' },
			} )
		).toEqual( [] );
	} );

	it.each( [
		[ { key: 'venue', property: 'city' }, true ],
		[ { key: 'photo' }, true ],
		[ { key: 'photo', property: 'alt' }, false ],
		[ { key: 'format', property: 'label' }, false ],
		[ { key: 'venue', property: 'x' }, false ],
	] )( 'knows whether %o can be edited', ( args, expected ) => {
		expect( postMeta.canUserEditValue( { select, context, args } ) ).toBe(
			expected
		);
	} );

	it( 'lists the parts, and what an image has together with its address', () => {
		const list = postMeta.getFieldsList( { select, context } );
		expect( list.map( ( { label } ) => label ) ).toEqual( [
			'photo url',
			'photo alt',
			'photo',
			'venue city',
			'venue zip',
			'guests name',
			'format label',
			'topics',
		] );
		expect( list[ 0 ] ).toEqual( {
			label: 'photo url',
			type: 'string',
			args: { key: 'photo', property: 'url' },
			alongside: {
				id: { key: 'photo' },
				alt: { key: 'photo', property: 'alt' },
			},
		} );
		expect( list[ 7 ].type ).toBe( 'string' );
		expect( list[ 2 ].type ).toBe( 'number' );
	} );
} );
