import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	registerBlockType,
	unregisterBlockType,
	type Block,
} from '@wordpress/blocks';
import {
	getChoicesKey,
	getCombination,
	getDesignedSizes,
	getOptionGroups,
	getSizes,
	getSpaces,
	getStates,
} from '../get-versions';

const VIEWPORT = {
	mobile: '480px',
	tablet: '1024px',
	wide: { label: 'Extra large', min: '1600px' },
	narrow: { label: 'Narrow space', max: '300px', container: true },
};

const block = (
	name: string,
	clientId: string,
	attributes: object = {},
	innerBlocks: Block[] = []
) => ( { name, clientId, attributes, innerBlocks, isValid: true } ) as Block;

const sizes = getSizes( VIEWPORT );
const desktop = sizes.find( ( { key } ) => key === 'Desktop' )!;
const getKeys = ( blocks: Block[] ) =>
	getStates( blocks, sizes, ( { name } ) => name ).map(
		( { label, width, state } ) => [ label, width, state!.clientId ]
	);

describe( 'versions of a component', () => {
	beforeAll( () => {
		registerBlockType( 'test/item', {
			apiVersion: 3,
			title: 'Item',
			category: 'text',
			attributes: {},
			selectors: { states: { '-open': '[aria-expanded="true"]' } },
			supports: { states: { '-open': { label: 'Open' } } },
			save: () => null,
		} as any );
	} );
	afterAll( () => {
		unregisterBlockType( 'test/item' );
	} );

	it( 'have the sizes of the theme, each with a width that shows it', () => {
		expect( sizes.map( ( { label, width } ) => [ label, width ] ) ).toEqual(
			[
				[ 'Extra large', 1601 ],
				[ 'Desktop', 1280 ],
				[ 'Tablet', 1023 ],
				[ 'Mobile', 479 ],
			]
		);
	} );

	it( 'have a state once, for the first block where someone designed it', () => {
		expect(
			getKeys( [ block( 'test/item', 'a' ), block( 'test/item', 'b' ) ] )
		).toEqual( [ [ 'Open', 1280, 'a' ] ] );
		expect(
			getKeys( [
				block( 'test/item', 'a' ),
				block( 'test/item', 'b', { style: { '-open': {} } } ),
			] )
		).toEqual( [ [ 'Open', 1280, 'b' ] ] );
	} );

	it( 'have a state in a size only when someone designed it there', () => {
		expect(
			getKeys( [
				block( 'test/item', 'a', {
					style: { '@mobile': { '-open': {} } },
				} ),
			] )
		).toEqual( [
			[ 'Open', 1280, 'a' ],
			[ 'Open', 479, 'a' ],
		] );
	} );

	it( 'leave out the blocks of another component', () => {
		expect(
			getKeys( [
				block( 'core/block', 'a', {}, [ block( 'test/item', 'b' ) ] ),
			] )
		).toEqual( [] );
	} );

	it( 'have the spaces that a block has styles for', () => {
		expect(
			getSpaces( [ block( 'test/item', 'a' ) ], VIEWPORT, desktop )
		).toEqual( [] );
		expect(
			getSpaces(
				[ block( 'test/item', 'a', { style: { '@narrow': {} } } ) ],
				VIEWPORT,
				desktop
			)
		).toMatchObject( [
			{
				label: 'Narrow space',
				width: 1280,
				componentWidth: 300,
				state: { clientId: 'a', name: '@narrow' },
			},
		] );
	} );

	it( 'know which sizes someone designed', () => {
		expect(
			getDesignedSizes(
				[
					block( 'test/item', 'a', { style: { '@wide': {} } }, [
						block( 'test/item', 'b', {
							metadata: {
								blockVisibility: {
									viewport: { mobile: false },
								},
							},
						} ),
					] ),
				],
				sizes
			)
		).toEqual( [ 'wide', 'Mobile' ] );
	} );

	it( 'have a row for each option, and combinations on request', () => {
		const option = ( name: string, ...values: string[] ) => ( {
			name,
			label: name,
			isPreset: false,
			defaultValue: values[ 0 ],
			shownValue: values[ 0 ],
			clientIds: [ name ],
			choices: values.map( ( value ) => ( {
				value,
				label: value.toUpperCase(),
				hiddenIds: [],
				hasAttributes: value !== values[ 0 ],
			} ) ),
		} );
		const groups = getOptionGroups(
			[
				option( 'ratio', 'a', 'b', 'c', 'd', 'e' ),
				option( 'side', 'left', 'right' ),
				option( 'style', 'x', 'y', 'z' ),
			],
			desktop
		);
		expect( groups.map( ( { versions } ) => versions.length ) ).toEqual( [
			5, 2, 3,
		] );
		const choices = { side: 'right', ratio: 'b' };
		expect( getCombination( groups, choices ) ).toMatchObject( {
			key: getChoicesKey( { ratio: 'b', side: 'right' } ),
			label: 'RIGHT, B',
			choices: [ { value: 'right' }, { value: 'b' } ],
		} );
		expect( getCombination( groups, { side: 'gone' } ) ).toBeUndefined();
	} );
} );
