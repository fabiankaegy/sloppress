import {
	afterAll,
	beforeAll,
	beforeEach,
	describe,
	expect,
	it,
	vi,
} from 'vitest';
import { createRegistry, select as defaultSelect } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import {
	createBlock,
	registerBlockBindingsSource,
	registerBlockType,
	store as blocksStore,
	unregisterBlockBindingsSource,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { store } from '../../store';
import { getBoundFields, isFieldEditable, isFieldEmpty } from '../bound-fields';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

const VALUES: Record< string, unknown > = {
	filled: 'Ada',
	zero: 0,
	blank: ' ',
	missing: undefined,
	off: false,
	list: [],
};
const BLOCKS = [
	'core/group',
	'core/query',
	'core/repeat',
	'core/post-date',
	'core/text',
];
const ITEMS = [ { label: 'Name', type: 'string', args: { property: 'name' } } ];

describe( 'bound fields', () => {
	let registry: ReturnType< typeof createRegistry >;
	let select: SelectFunction;

	beforeAll( () => {
		for ( const name of BLOCKS ) {
			registerBlockType( name, {
				apiVersion: 3,
				title: name,
				category: 'text',
				attributes: {
					content: {
						type: name === 'core/repeat' ? 'array' : 'rich-text',
					},
					metadata: { type: 'object' },
				},
				save: () => null,
			} );
		}
		registerBlockBindingsSource( {
			name: 'test/fields',
			label: 'Fields',
			getValues: ( { bindings }: any ) =>
				Object.fromEntries(
					Object.entries( bindings ).map(
						( [ attribute, { args } ]: any ) => [
							attribute,
							VALUES[ args.key ],
						]
					)
				),
			setValues: () => {},
			canUserEditValue: ( { args }: any ) => args.key !== 'zero',
			getFieldsList: () => [
				{ label: 'Text', type: 'string', args: { key: 'filled' } },
				{ label: 'Number', type: 'integer', args: { key: 'blank' } },
				{
					label: 'People',
					type: 'array',
					args: { key: 'people' },
					items: ITEMS,
				},
			],
		} );
		// The source for the items gets what is known about their list.
		registerBlockBindingsSource( {
			name: 'test/item',
			label: 'Item',
			usesContext: [ 'repeat/item' ],
			setValues: () => {},
			canUserEditValue: ( { context, args }: any ) => {
				const { fields, isEditable } = context[ 'repeat/item' ];
				return (
					isEditable &&
					fields.some(
						( field: any ) => field.args.property === args.key
					)
				);
			},
		} );
	} );

	afterAll( () => {
		BLOCKS.forEach( ( name ) => unregisterBlockType( name ) );
		unregisterBlockBindingsSource( 'test/fields' );
		unregisterBlockBindingsSource( 'test/item' );
	} );

	beforeEach( () => {
		registry = createRegistry();
		registry.register( store );
		registry.register( blocksStore );
		// The blocks and sources are registered in the default registry.
		select = ( ( descriptor: any ) =>
			descriptor === blocksStore || descriptor?.name === 'core/blocks'
				? defaultSelect( descriptor )
				: registry.select( descriptor ) ) as SelectFunction;
		registry.dispatch( store ).updateSettings( {
			__experimentalBlockBindingsSupportedAttributes: Object.fromEntries(
				BLOCKS.map( ( name ) => [ name, [ 'content' ] ] )
			),
		} as any );
	} );

	const bound = ( key: string, name = 'core/text', source = 'test/fields' ) =>
		createBlock( name, {
			metadata: { bindings: { content: { source, args: { key } } } },
		} );
	const getKeys = ( block: Block ) => {
		registry.dispatch( store ).resetBlocks( [ block ] );
		return getBoundFields( select, block.clientId ).map(
			( { args } ) => args?.key
		);
	};

	it( 'finds the fields in a block and the blocks inside it', () => {
		expect(
			getKeys(
				createBlock( 'core/group', {}, [
					bound( 'filled' ),
					createBlock( 'core/group', {}, [ bound( 'blank' ) ] ),
				] )
			)
		).toEqual( [ 'filled', 'blank' ] );
	} );

	it( 'ignores the fields of other posts, pattern overrides, and unknown sources', () => {
		expect(
			getKeys(
				createBlock( 'core/group', {}, [
					createBlock( 'core/query', {}, [ bound( 'filled' ) ] ),
					bound( 'filled', 'core/text', 'core/pattern-overrides' ),
					bound( 'filled', 'core/text', 'test/unknown' ),
				] )
			)
		).toEqual( [] );
	} );

	it.each( [
		[ 'filled', false ],
		[ 'zero', false ],
		[ 'blank', true ],
		[ 'missing', true ],
		[ 'off', true ],
		[ 'list', true ],
	] )( 'checks if the field "%s" is empty', ( key, isEmpty ) => {
		const block = bound( key );
		registry.dispatch( store ).resetBlocks( [ block ] );
		const [ field ] = getBoundFields( select, block.clientId );
		expect( isFieldEmpty( select, field, {} ) ).toBe( isEmpty );
	} );

	it.each( [
		[ 'a text field', 'filled', 'core/text', true ],
		[ 'a field the user may not edit', 'zero', 'core/text', false ],
		[ 'a number in a text block', 'blank', 'core/text', false ],
		[ 'a block with more settings', 'filled', 'core/post-date', false ],
	] )( 'checks if %s can be edited', ( _, key, name, isEditable ) => {
		const block = bound( key, name );
		registry.dispatch( store ).resetBlocks( [ block ] );
		const [ field ] = getBoundFields( select, block.clientId );
		expect( isFieldEditable( select, field, {} ) ).toBe( isEditable );
	} );

	describe( 'in a list', () => {
		const list = ( key: string ) => {
			const block = bound( key, 'core/repeat' );
			block.innerBlocks = [
				createBlock( 'core/group', {}, [
					bound( 'name', 'core/text', 'test/item' ),
					bound( 'other', 'core/text', 'test/item' ),
				] ),
			];
			return block;
		};
		const getFields = ( block: Block ) => {
			registry.dispatch( store ).resetBlocks( [ block ] );
			return getBoundFields( select, '', true );
		};

		it( 'only the list belongs to the blocks around it', () => {
			expect( getKeys( list( 'people' ) ) ).toEqual( [ 'people' ] );
		} );

		it( 'the items know their list', () => {
			const [ people, ...items ] = getFields( list( 'people' ) );
			expect( items.map( ( { args } ) => args?.key ) ).toEqual( [
				'name',
				'other',
			] );
			expect( items.every( ( item ) => item.list === people ) ).toBe(
				true
			);
		} );

		it( 'only a part that the items have can be edited', () => {
			const [ people, name, other ] = getFields( list( 'people' ) );
			expect( isFieldEditable( select, people, {} ) ).toBe( true );
			expect( isFieldEditable( select, name, {} ) ).toBe( true );
			expect( isFieldEditable( select, other, {} ) ).toBe( false );
		} );

		it( 'the items of a list that the user may not edit are closed', () => {
			const [ people, name ] = getFields( list( 'people' ) );
			const source = { ...people.source, canUserEditValue: () => false };
			expect(
				isFieldEditable(
					select,
					{ ...name, list: { ...people, source } },
					{}
				)
			).toBe( false );
		} );
	} );
} );
