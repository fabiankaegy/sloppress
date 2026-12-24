import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	createBlock,
	parse,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { carrySlots } from '../carry-slots';

const BLOCKS = [ 'core/slot', 'test/text', 'test/group' ];

const text = ( content: string ) => createBlock( 'test/text', { content } );
const slot = ( name: string, content: string ) =>
	createBlock( 'test/group', { metadata: { name, slot: { type: 'free' } } }, [
		text( content ),
	] );
const SLOTS =
	'<!-- wp:slot {"name":"Cards"} /--><!-- wp:slot {"name":"Footer"} /-->';

describe( 'carrySlots', () => {
	beforeAll( () => {
		BLOCKS.forEach( ( name ) =>
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				attributes: {
					content: { type: 'string' },
					name: { type: 'string' },
					metadata: { type: 'object' },
				},
				save: () => null,
			} )
		);
	} );
	afterAll( () => {
		BLOCKS.forEach( unregisterBlockType );
	} );

	it( 'moves a slot to the one with the same name', () => {
		const footer = slot( 'Footer', 'Mine' );
		const from = [
			createBlock( 'test/group', {}, [
				slot( 'Cards', 'Mine' ),
				footer,
			] ),
		];
		const result = carrySlots( SLOTS, from, [ slot( 'Cards', 'Sample' ) ] );
		expect(
			parse( result.slots! ).map( ( { attributes } ) => attributes.name )
		).toEqual( [ 'Cards' ] );
		// What is left has to find a place on its own.
		const [ cards, other ] = result.from[ 0 ].innerBlocks;
		expect( cards.innerBlocks ).toEqual( [] );
		expect( other.innerBlocks ).toEqual( footer.innerBlocks );
		expect( result.to[ 0 ].innerBlocks ).toEqual( [] );
	} );

	it( 'changes nothing when no slot has the same name', () => {
		const from = [ slot( 'Cards', 'Mine' ) ];
		const to = [ slot( 'Items', 'Sample' ) ];
		expect( carrySlots( SLOTS, from, to ) ).toEqual( { from, to } );
		expect( carrySlots( undefined, from, from ) ).toEqual( {
			from,
			to: from,
		} );
	} );
} );
