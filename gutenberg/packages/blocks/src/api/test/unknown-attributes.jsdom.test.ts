import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { cloneBlock, createBlock, switchToBlockType } from '../factory';
import parse from '../parser';
import { registerBlockType, unregisterBlockType } from '../registration';
import serialize from '../serializer';

const attributes = {
	title: { type: 'string' },
	level: { type: 'integer', enum: [ 2, 3 ], default: 2 },
};

const register = ( name: string, settings: object ) =>
	registerBlockType( name, {
		apiVersion: 3,
		title: name,
		category: 'text',
		save: () => null,
		...settings,
	} as Parameters< typeof registerBlockType >[ 1 ] );

describe( 'attributes with the source `unknown`', () => {
	const markup =
		'<!-- wp:test/card {"title":"Now","headline":"Before \\u0026 after","items":[{"text":"One"}],"level":"big"} /-->';

	beforeEach( () => {
		register( 'test/card', {
			attributes: {
				...attributes,
				rest: { type: 'object', source: 'unknown' },
			},
		} );
	} );

	afterEach( () => {
		unregisterBlockType( 'test/card' );
	} );

	it( 'have what the block type does not know', () => {
		expect( parse( markup )[ 0 ].attributes ).toEqual( {
			title: 'Now',
			level: 2,
			rest: {
				headline: 'Before & after',
				items: [ { text: 'One' } ],
				level: 'big',
			},
		} );
		expect(
			parse( '<!-- wp:test/card {"title":"Now"} /-->' )[ 0 ].attributes
				.rest
		).toBeUndefined();
	} );

	it( 'are saved like they were', () => {
		const [ block ] = parse( markup );
		block.attributes.title = 'Later';
		expect( parse( serialize( block ) )[ 0 ].attributes ).toEqual(
			block.attributes
		);
		expect( serialize( block ) ).not.toContain( '"rest"' );
	} );

	it( 'stay in copies', () => {
		const [ block ] = parse( markup );
		expect( serialize( cloneBlock( block ) ) ).toBe( serialize( block ) );
		expect( serialize( createBlock( block.name, block.attributes ) ) ).toBe(
			serialize( block )
		);
	} );

	it( 'stay when a transform puts the block into another one', () => {
		register( 'test/group', {
			save: () => null,
			transforms: {
				from: [
					{
						type: 'block',
						blocks: [ '*' ],
						isMultiBlock: true,
						__experimentalConvert: (
							blocks: ReturnType< typeof parse >
						) =>
							createBlock(
								'test/group',
								{},
								blocks.map( ( block ) =>
									createBlock( block.name, block.attributes )
								)
							),
					},
				],
			},
		} );
		const [ block ] = parse( markup );
		const [ group ] = switchToBlockType( block, 'test/group' )!;
		expect( serialize( group.innerBlocks ) ).toBe( serialize( block ) );
		unregisterBlockType( 'test/group' );
	} );

	it( 'give way to a value that the block has now', () => {
		const [ block ] = parse( markup );
		block.attributes.level = 3;
		expect( parse( serialize( block ) )[ 0 ].attributes ).toMatchObject( {
			level: 3,
			rest: { headline: 'Before & after' },
		} );
		expect( serialize( block ) ).not.toContain( 'big' );
	} );

	it( 'are only for block types that have one', () => {
		register( 'test/other', { attributes } );
		const [ block ] = parse( markup.replace( 'card', 'other' ) );
		expect( block.attributes ).toEqual( { title: 'Now', level: 2 } );
		expect( serialize( block ) ).toBe(
			'<!-- wp:test/other {"title":"Now"} /-->'
		);
		unregisterBlockType( 'test/other' );
	} );
} );
