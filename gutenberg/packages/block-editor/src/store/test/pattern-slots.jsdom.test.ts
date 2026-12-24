import { afterAll, beforeAll, beforeEach, describe, expect, it } from 'vitest';
import {
	createBlock,
	getBlockTypes,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createRegistry } from '@wordpress/data';
import { storeConfig } from '..';
import { STORE_NAME } from '../constants';
import * as privateActions from '../private-actions';
import * as privateSelectors from '../private-selectors';
import { unlock } from '../../lock-unlock';

type Registry = ReturnType< typeof createRegistry >;

const BINDINGS = { __default: { source: 'core/pattern-overrides' } };

const slot = ( accepts: unknown, innerBlocks: Block[] = [] ) =>
	createBlock(
		'core/group',
		{ metadata: { name: 'Slot', slot: accepts } },
		innerBlocks
	);

describe( 'pattern slots', () => {
	let registry: Registry;

	const select = () => registry.select( STORE_NAME ) as any;
	const mode = ( { clientId }: Block ) =>
		select().getBlockEditingMode( clientId );

	// Adds instances to the editor, with the blocks that their patterns have.
	const load = ( instances: Array< [ Block, Block[] ] > ) => {
		const {
			insertBlock,
			replaceInnerBlocks,
			setHasControlledInnerBlocks,
			updateBlockListSettings,
		} = registry.dispatch( STORE_NAME ) as any;
		insertBlock( instances[ 0 ][ 0 ] );
		for ( const [ { clientId }, innerBlocks ] of instances ) {
			setHasControlledInnerBlocks( clientId, true );
			replaceInnerBlocks( clientId, innerBlocks );
		}
		for ( const clientId of select().getClientIdsWithDescendants() ) {
			updateBlockListSettings( clientId, {} );
		}
	};

	beforeAll( () => {
		for ( const name of [ 'block', 'group', 'paragraph', 'quote' ] ) {
			registerBlockType( `core/${ name }`, {
				apiVersion: 3,
				title: name,
				category: 'text',
				attributes: {
					metadata: { type: 'object' },
					ref: { type: [ 'number', 'string' ] },
				},
				save: () => null,
			} as any );
		}
	} );

	afterAll( () => {
		getBlockTypes().forEach( ( { name } ) => unregisterBlockType( name ) );
	} );

	beforeEach( () => {
		registry = createRegistry();
		const store = registry.registerStore( STORE_NAME, storeConfig as any );
		unlock( store ).registerPrivateSelectors( privateSelectors );
		unlock( store ).registerPrivateActions( privateActions );
	} );

	it( 'edits blocks in a slot as if they were outside of the pattern', () => {
		const paragraph = createBlock( 'core/paragraph' );
		const area = slot( { type: 'free' }, [ paragraph ] );
		const fixed = createBlock( 'core/paragraph' );
		const instance = createBlock( 'core/block' );
		load( [ [ instance, [ fixed, area ] ] ] );

		expect( mode( fixed ) ).toBe( 'disabled' );
		expect( mode( area ) ).toBe( 'contentOnly' );
		expect( mode( paragraph ) ).toBe( 'default' );

		const { canInsertBlockType, canMoveBlock, canRemoveBlock } = select();
		expect( canInsertBlockType( 'core/quote', area.clientId ) ).toBe(
			true
		);
		expect( canInsertBlockType( 'core/quote', instance.clientId ) ).toBe(
			false
		);
		expect( canMoveBlock( paragraph.clientId ) ).toBe( true );
		expect( canRemoveBlock( paragraph.clientId ) ).toBe( true );
		expect( canMoveBlock( area.clientId ) ).toBe( false );
		expect( canRemoveBlock( area.clientId ) ).toBe( false );
		expect( canRemoveBlock( fixed.clientId ) ).toBe( false );
	} );

	it( 'edits the overrides of a pattern in a slot', () => {
		const title = createBlock( 'core/paragraph', {
			metadata: { name: 'Title', bindings: BINDINGS },
		} );
		const fixed = createBlock( 'core/paragraph' );
		const card = createBlock( 'core/block' );
		load( [
			[
				createBlock( 'core/block' ),
				[ slot( { type: 'free' }, [ card ] ) ],
			],
			[ card, [ title, fixed ] ],
		] );

		expect( mode( card ) ).toBe( 'default' );
		expect( mode( title ) ).toBe( 'contentOnly' );
		expect( mode( fixed ) ).toBe( 'disabled' );
	} );

	it( 'keeps the slots of a pattern closed that is a fixed part of another pattern', () => {
		const paragraph = createBlock( 'core/paragraph' );
		const area = slot( { type: 'free' }, [ paragraph ] );
		const card = createBlock( 'core/block' );
		load( [
			[ createBlock( 'core/block' ), [ card ] ],
			[ card, [ area ] ],
		] );

		expect( mode( card ) ).toBe( 'disabled' );
		expect( mode( area ) ).toBe( 'disabled' );
		expect( mode( paragraph ) ).toBe( 'disabled' );
		expect(
			select().canInsertBlockType( 'core/quote', area.clientId )
		).toBe( false );
	} );

	it( 'does not treat the container as a slot while the pattern is edited', () => {
		const area = slot( {
			type: 'free',
			allowedBlocks: [ 'core/quote' ],
		} );
		( registry.dispatch( STORE_NAME ) as any ).insertBlock( area );
		( registry.dispatch( STORE_NAME ) as any ).updateBlockListSettings(
			area.clientId,
			{}
		);

		expect( mode( area ) ).toBe( 'default' );
		expect(
			select().canInsertBlockType( 'core/paragraph', area.clientId )
		).toBe( true );
	} );

	it.each( [
		[ {}, true, true ],
		[ { allowedBlocks: [ 'core/quote' ] }, true, false ],
		[ { allowedPatterns: [ 'theme/card' ] }, false, true ],
		[
			{
				allowedBlocks: [ 'core/quote' ],
				allowedPatterns: [ 'theme/card' ],
			},
			true,
			true,
		],
	] )( 'accepts what %j lists', ( accepts, quote, pattern ) => {
		const area = slot( { type: 'free', ...accepts } );
		load( [ [ createBlock( 'core/block' ), [ area ] ] ] );

		const { canInsertBlockType } = select();
		expect( canInsertBlockType( 'core/quote', area.clientId ) ).toBe(
			quote
		);
		expect( canInsertBlockType( 'core/block', area.clientId ) ).toBe(
			pattern
		);
	} );

	it.each( [ true, 'Slot', {}, { optional: true }, { type: 'extend' } ] )(
		'keeps a container closed that is defined as %j',
		( accepts ) => {
			const area = slot( accepts );
			load( [ [ createBlock( 'core/block' ), [ area ] ] ] );
			expect( mode( area ) ).toBe( 'disabled' );
		}
	);
} );
