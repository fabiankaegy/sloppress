import { describe, expect, it } from 'vitest';
import type { Block } from '@wordpress/blocks';
import { estimateRatio } from '../estimate';

const block = (
	name: string,
	attributes: Record< string, unknown > = {},
	innerBlocks: Block[] = []
) => ( { name, attributes, innerBlocks } ) as unknown as Block;

const image = block( 'core/image', { aspectRatio: '1' } );

describe( 'estimateRatio', () => {
	it( 'adds up blocks and the space inside of them', () => {
		const spacers = [
			block( 'core/spacer', { height: '100px' } ),
			block( 'core/spacer', { height: '76px' } ),
		];
		expect( estimateRatio( spacers, 1000 ) ).toBe( 0.2 );
		expect(
			estimateRatio(
				[
					block(
						'core/group',
						{
							style: {
								spacing: {
									padding: {
										top: 'var:preset|spacing|50',
										bottom: '50px',
									},
								},
							},
						},
						spacers
					),
				],
				1000
			)
		).toBe( 0.3 );
	} );

	it( 'puts columns next to each other', () => {
		const column = block( 'core/column', {}, [ image ] );
		expect(
			estimateRatio(
				[ block( 'core/columns', {}, [ column, column ] ) ],
				1024
			)
		).toBeCloseTo( 500 / 1024 );
	} );

	it( 'splits the items of a grid into rows', () => {
		const getGrid = ( count: number ) =>
			estimateRatio( [
				block(
					'core/group',
					{ layout: { type: 'grid', columnCount: 2 } },
					new Array( count ).fill( image )
				),
			] );
		expect( getGrid( 2 ) ).toBe( getGrid( 1 ) );
		expect( getGrid( 3 ) ).toBeGreaterThan( getGrid( 2 ) );
	} );

	it( 'gives long text more lines', () => {
		const getText = ( length: number ) =>
			estimateRatio( [
				block( 'core/paragraph', { content: 'a'.repeat( length ) } ),
			] );
		expect( getText( 2000 ) ).toBeGreaterThan( getText( 20 ) );
	} );

	it( 'copes with values that are not a length', () => {
		const ratio = estimateRatio( [
			block( 'core/cover', {
				minHeight: 'tall',
				style: { spacing: { padding: 'none' } },
			} ),
			block( 'core/columns' ),
			block( 'core/gallery' ),
			block( 'core/image', { aspectRatio: 'auto', width: null } ),
		] );
		expect( ratio ).toBeGreaterThan( 0 );
		expect( Number.isFinite( ratio ) ).toBe( true );
	} );

	it( 'falls back when an attribute makes the height unknown', () => {
		const ratio = estimateRatio( [
			block( 'core/media-text', { mediaWidth: 'wide' } ),
		] );
		expect( ratio ).toBeGreaterThan( 0 );
		expect( Number.isFinite( ratio ) ).toBe( true );
	} );
} );
