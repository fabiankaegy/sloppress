import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import { registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import item, { selectItemPart } from '../item';
import type { BindingSelect } from '../types';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const attachment = { kind: 'postType', name: 'attachment' };
const part = ( label: string, property?: string, more = {} ) =>
	( {
		label,
		type: 'string',
		args: property ? { property } : {},
		...more,
	} ) as BlockBindingsSourceField;
const fields = [
	part( 'Photo', 'photo.url', { type: 'url', entity: attachment } ),
	part( 'Photo: Alternative text', 'photo.alt', { entity: attachment } ),
	part( 'Photo: ID', 'photo', { type: 'id' } ),
	part( 'Name', 'name' ),
	part( 'City', 'home.city' ),
];
const value = { photo: 7, name: 'Ana & Jo', home: { city: 'Bern', zip: 3000 } };

const store = {
	getBlockName: () => 'test/text',
	getEntityRecord: () => ( {
		source_url: 'https://example.org/a.jpg',
		alt_text: 'A "red" <door>',
	} ),
};
const select = ( () => store ) as unknown as BindingSelect;

const show = ( property: string | undefined, more = {} ) =>
	item.getValues( {
		select,
		clientId: 'a',
		context: { 'repeat/item': { value, fields, ...more } },
		bindings: { content: { args: { property } } },
	} ).content;

describe( 'the item of a list', () => {
	beforeAll( () => {
		registerBlockType( 'test/text', {
			apiVersion: 3,
			title: 'Text',
			category: 'text',
			attributes: { content: { type: 'string' } },
			save: () => null,
		} );
	} );
	afterAll( () => {
		unregisterBlockType( 'test/text' );
	} );

	it.each( [
		[ 'a text', 'name', 'Ana & Jo' ],
		[ 'a field of a group', 'home.city', 'Bern' ],
		[ 'the address of an image', 'photo.url', 'https://example.org/a.jpg' ],
		[ 'an alternative text', 'photo.alt', 'A "red" <door>' ],
		[ 'nothing for a group', 'home', undefined ],
		[ 'nothing for an unknown part', 'other', undefined ],
	] )( 'shows %s', ( name, property, expected ) => {
		expect( show( property ) ).toBe( expected );
	} );

	it( 'shows an item that is a value of its own', () => {
		expect(
			show( undefined, { value: 'Snow', fields: [ part( 'Tag' ) ] } )
		).toBe( 'Snow' );
	} );

	it( 'shows the parts that a source gives by their name', () => {
		expect(
			selectItemPart(
				select,
				{ value: { 'photo.url': '/b.jpg' }, fields },
				{ property: 'photo.url' }
			)
		).toBe( '/b.jpg' );
	} );

	it( 'shows the name of a part where the items are not known', () => {
		expect( show( 'name', { value: undefined } ) ).toBe( 'Name' );
	} );

	it( 'shows the name of a part outside of a list', () => {
		expect(
			item.getValues( {
				select,
				context: {},
				bindings: { content: { args: { property: 'name' } } },
			} ).content
		).toBe( 'name' );
	} );

	it( 'keeps the rest of the item when a part changes', () => {
		const setValue = vi.fn();
		item.setValues( {
			context: { 'repeat/item': { value, fields, setValue } },
			bindings: {
				content: {
					args: { property: 'home.city' },
					newValue: 'Biel &amp; Bern',
				},
				// The address belongs to the image, and not to the item.
				url: {
					args: { property: 'photo.url' },
					newValue: 'https://example.org/b.jpg',
				},
				id: { args: { property: 'photo' }, newValue: 8 },
			},
		} );
		expect( setValue.mock.calls ).toEqual( [
			[
				{
					photo: 8,
					name: 'Ana & Jo',
					home: { city: 'Biel & Bern', zip: 3000 },
				},
			],
		] );
	} );

	it( 'does not change the item when nothing that belongs to it changes', () => {
		const setValue = vi.fn();
		item.setValues( {
			context: { 'repeat/item': { value, fields, setValue } },
			bindings: {
				url: { args: { property: 'photo.url' }, newValue: '/b.jpg' },
				content: { args: { property: 'other' }, newValue: 'x' },
			},
		} );
		expect( setValue ).not.toHaveBeenCalled();
	} );

	it.each( [
		[ 'a text', true, 'name', true ],
		[ 'a list that the user may not edit', false, 'name', false ],
		[ 'the address of an image', true, 'photo.url', false ],
		[ 'an unknown part', true, 'other', false ],
	] )( 'checks if %s can be edited', ( name, isEditable, property, can ) => {
		expect(
			item.canUserEditValue( {
				context: { 'repeat/item': { value, fields, isEditable } },
				args: { property },
			} )
		).toBe( can );
	} );
} );
