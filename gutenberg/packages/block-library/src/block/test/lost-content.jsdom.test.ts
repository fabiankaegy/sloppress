import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	getBlockTypes,
	parse,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { InnerBlocks } from '@wordpress/block-editor';
import { createElement } from '@wordpress/element';
import { applyPatternInstance, serializeSlots } from '../instance';
import { getLostContent } from '../lost-content';

const OVERRIDES =
	'"bindings":{"__default":{"source":"core/pattern-overrides"}}';

const label = ( name: string ) =>
	`<!-- wp:label {"metadata":{"name":"${ name }",${ OVERRIDES }}} /-->`;
const slot = ( name: string, definition = '"type":"free"' ) =>
	`<!-- wp:box {"metadata":{"name":"${ name }","slot":{${ definition }}}} /-->`;

describe( 'getLostContent', () => {
	beforeAll( () => {
		const settings = { apiVersion: 3, category: 'text', title: 'Test' };
		registerBlockType( 'core/label', {
			...settings,
			attributes: {
				text: { type: 'string' },
				metadata: { type: 'object' },
			},
			save: () => null,
		} );
		registerBlockType( 'core/slot', {
			...settings,
			attributes: { name: { type: 'string' } },
			save: () => createElement( InnerBlocks.Content ),
		} );
		registerBlockType( 'core/box', {
			...settings,
			attributes: { metadata: { type: 'object' } },
			save: () => createElement( InnerBlocks.Content ),
		} );
	} );

	afterAll( () => {
		getBlockTypes().forEach( ( { name } ) => unregisterBlockType( name ) );
	} );

	const getLost = (
		markup: string,
		attributes: Parameters< typeof getLostContent >[ 2 ]
	) => {
		const pattern = parse( markup );
		return getLostContent(
			pattern,
			applyPatternInstance( pattern, {} ),
			attributes
		).map( ( { name, target } ) => [ name, target ] );
	};
	const getSlots = ( ...names: string[] ) =>
		serializeSlots(
			Object.fromEntries(
				names.map( ( name ) => [
					name,
					parse( '<!-- wp:label /--><!-- wp:label /-->' ),
				] )
			)
		);

	it( 'finds nothing while the pattern has a place for everything', () => {
		expect(
			getLost( label( 'Title' ) + slot( 'Items' ), {
				content: { Title: { text: 'A' }, Empty: {} },
				slots: getSlots( 'Items' ),
			} )
		).toEqual( [] );
	} );

	it( 'suggests the only free slot that accepts the blocks', () => {
		const slots = getSlots( 'Gone' );
		expect( getLost( slot( 'New' ), { slots } ) ).toEqual( [
			[ 'Gone', 'New' ],
		] );
		expect( getLost( slot( 'A' ) + slot( 'B' ), { slots } ) ).toEqual( [
			[ 'Gone', undefined ],
		] );
		expect(
			getLost(
				slot( 'A' ) +
					slot( 'B', '"type":"free","allowedBlocks":["core/box"]' ) +
					slot( 'C', '"type":"repeat","max":1' ),
				{ slots }
			)
		).toEqual( [ [ 'Gone', 'A' ] ] );
		expect(
			getLost( slot( 'New' ), { slots: getSlots( 'Gone', 'New' ) } )
		).toEqual( [ [ 'Gone', undefined ] ] );
	} );

	it( 'suggests the only free block with the same attributes', () => {
		const content = { Gone: { text: 'A' } };
		expect( getLost( label( 'New' ), { content } ) ).toEqual( [
			[ 'Gone', 'New' ],
		] );
		expect(
			getLost( label( 'New' ), { content: { Gone: { url: 'A' } } } )
		).toEqual( [ [ 'Gone', undefined ] ] );
		expect(
			getLost( label( 'New' ) + label( 'Other' ), { content } )
		).toEqual( [ [ 'Gone', undefined ] ] );
	} );
} );
