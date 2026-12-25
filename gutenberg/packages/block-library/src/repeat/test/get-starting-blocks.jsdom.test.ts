import { afterAll, beforeAll, describe, expect, it, vi } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { init as initHeading } from '../../heading';
import { init as initImage } from '../../image';
import { init as initParagraph } from '../../paragraph';
import { getStartingBlocks } from '../get-starting-blocks';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

type ListedField = { type: string; alongside?: Record< string, unknown > };

const part = ( property: string, type = 'string', more = {} ) =>
	( {
		label: property,
		type,
		args: { property },
		settings: {},
		...more,
	} ) as BlockBindingsSourceField;
const photo = [
	part( 'photo.url', 'url', {
		alongside: { alt: { property: 'photo.alt' } },
	} ),
	part( 'photo.alt' ),
	part( 'photo.caption' ),
];

// The name of each block, and the parts that it shows.
const describeBlocks = ( fields: BlockBindingsSourceField[] ) =>
	getStartingBlocks( fields ).map( ( { name, attributes } ) => [
		name,
		Object.fromEntries(
			Object.entries(
				( attributes.metadata as any )?.bindings ?? {}
			).map( ( [ attribute, { args } ]: any ) => [
				attribute,
				args.property,
			] )
		),
	] );

describe( 'getStartingBlocks', () => {
	beforeAll( () => {
		initHeading();
		initImage();
		initParagraph();
		registerBlockBindingsSource( {
			name: 'core/item',
			label: 'Item',
			getFieldsList: ( { context }: any ) =>
				context[ 'repeat/item' ].fields.map(
					( field: ListedField ) => ( {
						...field,
						type: field.type === 'id' ? 'number' : 'string',
					} )
				),
		} );
	} );
	afterAll( () => unregisterBlockBindingsSource( 'core/item' ) );

	it( 'starts with the image, a heading, and the other texts', () => {
		expect(
			describeBlocks( [ part( 'name' ), part( 'role' ), ...photo ] )
		).toEqual( [
			[ 'core/image', { url: 'photo.url', alt: 'photo.alt' } ],
			[ 'core/heading', { content: 'name' } ],
			[ 'core/paragraph', { content: 'role' } ],
		] );
	} );

	it( 'has no heading for a list with one text', () => {
		expect( describeBlocks( [ part( 'name' ) ] ) ).toEqual( [
			[ 'core/paragraph', { content: 'name' } ],
		] );
	} );

	it( 'leaves out addresses and numbers of other things', () => {
		expect(
			describeBlocks( [
				part( 'name' ),
				part( 'link', 'url' ),
				part( 'count', 'id' ),
			] )
		).toEqual( [ [ 'core/paragraph', { content: 'name' } ] ] );
	} );

	it( 'shows a date in a sentence, where it has a format', () => {
		const [ , date ] = getStartingBlocks( [
			part( 'name' ),
			part( 'day', 'date', { label: 'Day & time' } ),
		] );
		expect( String( date.attributes.content ) ).toBe(
			'<data class="wp-bit" value="core/item" data-property="day">Day &amp; time</data>'
		);
	} );
} );
