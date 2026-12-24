import { afterEach, describe, expect, it, vi } from 'vitest';
import {
	getBlockBindingsSource,
	registerBlockBindingsSource,
	unregisterBlockBindingsSource,
} from '@wordpress/blocks';
import type { BlockBindingsSourceField } from '@wordpress/blocks';
import { registerFieldsAsBindings } from '../fields';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const fields: BlockBindingsSourceField[] = [
	{
		label: 'Title',
		type: 'string',
		args: { field: 'title' },
		settings: {
			size: { label: 'Size', type: 'string', default: 'full' },
			prefix: { label: 'Prefix' },
		},
	},
	{
		label: 'Date',
		type: 'date',
		args: { field: 'date' },
		settings: {},
	},
];

describe( 'registerFieldsAsBindings', () => {
	afterEach( () => {
		unregisterBlockBindingsSource( 'core/site-data' );
	} );

	it( 'connects a source that is only registered in PHP', () => {
		registerBlockBindingsSource( {
			name: 'core/site-data',
			label: 'Site',
			fields,
		} );
		registerFieldsAsBindings();

		const source = getBlockBindingsSource( 'core/site-data' )!;
		const args = { field: 'title', size: 'full' };
		expect(
			source.getFieldsList!( { select: undefined, context: {} } )
		).toEqual( [ { label: 'Title', type: 'string', args } ] );

		const select = () => ( {
			canUser: () => false,
			getEntityRecord: () => ( { name: 'Tom &amp; <Co' } ),
		} );
		expect(
			source.getValues!( {
				select,
				context: {},
				bindings: { alt: { args }, title: { args: { field: 'x' } } },
			} )
		).toEqual( { alt: 'Tom & <Co', title: 'Site' } );
		expect( source.setValues ).toBeUndefined();
	} );

	it( 'connects a source that has no fields yet', () => {
		registerBlockBindingsSource( {
			name: 'core/site-data',
			label: 'Site',
			fields: [],
		} );
		registerFieldsAsBindings();
		expect(
			getBlockBindingsSource( 'core/site-data' )!.getFieldsList!( {
				select: undefined,
				context: {},
			} )
		).toEqual( [] );
	} );

	it( 'keeps the JavaScript of a source', () => {
		const getValues = () => ( {} );
		registerBlockBindingsSource( {
			name: 'core/site-data',
			label: 'Site',
			fields,
			getValues,
		} );
		registerFieldsAsBindings();
		expect( getBlockBindingsSource( 'core/site-data' )?.getValues ).toBe(
			getValues
		);
	} );
} );
