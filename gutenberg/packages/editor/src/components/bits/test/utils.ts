import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { getAvailableBits, getBitAttributes, parseBit } from '../utils';

const field: BlockBindingsSourceField = {
	label: 'Year',
	type: 'string',
	args: { field: 'year' },
	settings: {
		startYear: { label: 'Start year', type: 'integer' },
		link: { label: 'Link', type: 'boolean', default: false },
		size: {
			label: 'Size',
			default: 's',
			elements: [
				{ value: 's', label: 'Small' },
				{ value: 'l', label: 'Large' },
			],
		},
	},
};

const toObject = ( attributes: Record< string, string > ) => ( {
	type: 'core/bit',
	attributes: {},
	unregisteredAttributes: { value: 'test/source', ...attributes },
} );

describe( 'bits', () => {
	beforeEach( () => {
		registerBlockBindingsSource( {
			name: 'test/source',
			label: 'Test',
			usesContext: [ 'postId' ],
			fields: [
				field,
				{
					label: 'Old price',
					type: 'string',
					args: { key: 'old-price' },
					settings: {},
					removed: true,
				},
				{ label: 'Address', type: 'url', args: {}, settings: {} },
				{
					label: 'Price',
					type: 'string',
					args: { key: 'price' },
					settings: {},
					post_types: [ 'product' ],
				},
			],
		} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
		registerBlockBindingsSource( {
			name: 'test/term',
			label: 'Term',
			usesContext: [ 'termId' ],
			fields: [
				{
					label: 'Term name',
					type: 'string',
					args: {},
					settings: {},
				},
			],
		} as Parameters< typeof registerBlockBindingsSource >[ 0 ] );
	} );

	afterEach( () => {
		unregisterBlockBindingsSource( 'test/source' );
		unregisterBlockBindingsSource( 'test/term' );
	} );

	it( 'reads the arguments with their types', () => {
		const bit = parseBit(
			toObject( {
				'data-field': 'year',
				'data-start-year': '2020',
				'data-link': 'true',
				'data-size': 'l',
			} )
		);
		expect( bit?.field.label ).toBe( 'Year' );
		expect( bit?.args ).toEqual( {
			field: 'year',
			startYear: 2020,
			link: true,
			size: 'l',
		} );
	} );

	it( 'uses the default for what is not valid, and drops what is not declared', () => {
		const bit = parseBit(
			toObject( {
				'data-field': 'year',
				'data-start-year': '20.5',
				'data-size': 'xl',
				'data-other': 'x',
			} )
		);
		expect( bit?.args ).toEqual( {
			field: 'year',
			startYear: null,
			link: false,
			size: 's',
		} );
	} );

	it( 'does not know a bit without its source or field', () => {
		expect( parseBit( toObject( { 'data-field': 'x' } ) )?.field ).not.toBe(
			field
		);
		expect(
			parseBit( { type: 'core/bit', attributes: { value: 'gone/x' } } )
		).toBeUndefined();
	} );

	it( 'knows a field that is not offered anymore', () => {
		const bit = parseBit( toObject( { 'data-key': 'old-price' } ) );
		expect( bit?.field.label ).toBe( 'Old price' );
		expect(
			getAvailableBits( { postType: 'post' } ).map(
				( { field: { label } } ) => label
			)
		).not.toContain( 'Old price' );
	} );

	it( 'saves only the settings that are not the default', () => {
		const bit = parseBit( toObject( { 'data-field': 'year' } ) )!;
		expect( getBitAttributes( bit ) ).toEqual( {
			value: 'test/source',
			'data-field': 'year',
		} );
		expect(
			getBitAttributes( {
				...bit,
				args: { ...bit.args, startYear: 2020, link: true },
			} )
		).toEqual( {
			value: 'test/source',
			'data-field': 'year',
			'data-start-year': '2020',
			'data-link': 'true',
		} );
	} );

	it( 'offers the fields that fit the context', () => {
		const getLabels = ( context: Record< string, unknown > ) =>
			getAvailableBits( context ).map( ( bit ) => bit.field.label );

		// A URL is not text, and a term is never known later.
		expect( getLabels( { postType: 'post' } ) ).toEqual( [ 'Year' ] );
		expect( getLabels( { postType: 'product' } ) ).toEqual( [
			'Year',
			'Price',
		] );
		expect( getLabels( { postType: 'post', termId: 1 } ) ).toEqual( [
			'Year',
			'Term name',
		] );
	} );
} );
