import { afterEach, describe, expect, it } from 'vitest';
import { registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import { createElement } from '@wordpress/element';
import {
	applyChanges,
	getBlockOptions,
	getCanDiffer,
	getDefaultChoice,
	getChanges,
	getPatternBlocks,
	getShownChoice,
	getUniqueSlug,
	keepOtherChoices,
	setBlockOption,
	setDefaultChoice,
	showChoice,
} from '../pattern-options';

const padding = { spacing: { padding: { top: '10px', left: '10px' } } };

const block = {
	backgroundColor: 'grey',
	style: padding,
	metadata: {
		name: 'Card',
		options: {
			color: {
				label: 'Color',
				choices: [
					{ value: 'grey' },
					{
						value: 'violet',
						attributes: {
							backgroundColor: 'violet',
							textColor: 'white',
							style: { border: { radius: '4px' } },
						},
					},
					{
						value: 'plain',
						attributes: {
							backgroundColor: null,
							style: { spacing: { padding: { left: null } } },
						},
					},
				],
			},
		},
	},
};

// What an instance gets for each choice, without the options themselves.
const getLooks = ( attributes: Record< string, any > ) =>
	Object.fromEntries(
		getBlockOptions( attributes ).color.choices.map( ( choice ) => {
			const { metadata, ...look } = applyChanges(
				attributes,
				choice.attributes ?? {}
			);
			return [ choice.value, look ];
		} )
	);

const canDiffer = ( key: string ) => key !== 'content';

describe( 'applyChanges', () => {
	it( 'merges objects, and removes what is null or left empty', () => {
		expect(
			applyChanges(
				{ color: 'red', style: padding, list: [ 1, 2 ] },
				{
					color: null,
					style: { spacing: { padding: { left: '20px' } } },
					list: [ 3 ],
					layout: { type: null },
				}
			)
		).toEqual( {
			style: { spacing: { padding: { top: '10px', left: '20px' } } },
			list: [ 3 ],
		} );
	} );

	it.each( [
		[ {}, { a: 1 } ],
		[ { a: { b: 1, c: 2 } }, { a: { b: 1 } } ],
		[ { a: { b: 1 } }, {} ],
		[ { a: 'text' }, { a: { b: 1 } } ],
		[ { a: [ 1 ] }, { a: [ 2 ], b: false } ],
	] )( 'undoes getChanges() from %j to %j', ( from, to ) => {
		expect( applyChanges( from, getChanges( from, to ) ) ).toEqual( to );
	} );
} );

describe( 'showChoice', () => {
	it.each( [ 'violet', 'plain' ] )(
		'makes the block look like %s without changing any choice',
		( value ) => {
			const shown = showChoice( block, 'color', value );
			const { metadata, ...look } = shown;

			expect( look ).toEqual( getLooks( block )[ value ] );
			expect( getLooks( shown ) ).toEqual( getLooks( block ) );
			expect( getShownChoice( [ shown ], 'color' ) ).toBe( value );
			expect( showChoice( shown, 'color', 'grey' ) ).toEqual( block );
		}
	);

	it( 'returns the same block if it looks like the choice', () => {
		expect( showChoice( block, 'color', 'grey' ) ).toBe( block );
	} );
} );

describe( 'keepOtherChoices', () => {
	it( 'gives a change to the choice that shows', () => {
		const before = showChoice( block, 'color', 'violet' );
		const after = keepOtherChoices(
			before,
			{ ...before, backgroundColor: 'purple', align: 'wide' },
			'color',
			'violet',
			canDiffer
		);

		expect( getLooks( after ) ).toEqual( {
			...getLooks( block ),
			violet: {
				...getLooks( block ).violet,
				backgroundColor: 'purple',
				align: 'wide',
			},
		} );
	} );

	it( 'applies what cannot differ to all choices', () => {
		const before = showChoice( block, 'color', 'violet' );
		const after = { ...before, content: 'New' };

		expect(
			keepOtherChoices( before, after, 'color', 'violet', canDiffer )
		).toBe( after );
	} );
} );

it( 'lets the default change without the other choices holding on to old values', () => {
	const changed = {
		...block,
		style: { spacing: { padding: { top: '50px', left: '10px' } } },
	};
	expect( getLooks( changed ).violet.style ).toEqual( {
		spacing: { padding: { top: '50px', left: '10px' } },
		border: { radius: '4px' },
	} );
} );

it( 'makes another choice the default without changing how any of them looks', () => {
	const next = showChoice(
		setBlockOption(
			block,
			'color',
			setDefaultChoice( getBlockOptions( block ).color, 'violet' )
		),
		'color',
		'violet'
	);
	const option = getBlockOptions( next ).color;

	expect( option.choices.map( ( { value } ) => value ) ).toEqual( [
		'grey',
		'violet',
		'plain',
	] );
	expect( option.default ).toBe( 'violet' );
	expect( getDefaultChoice( option ).attributes ).toBe( undefined );
	expect( setDefaultChoice( option, 'grey' ) ).not.toHaveProperty(
		'default'
	);
	expect( next.backgroundColor ).toBe( 'violet' );
	expect( getLooks( next ) ).toEqual( getLooks( block ) );
} );

describe( 'getShownChoice', () => {
	const option = { choices: [ { value: 'a' }, { value: 'b' } ] };
	const empty = setBlockOption( {}, 'color', option );

	it( 'uses the preferred choice only if the blocks look like it', () => {
		expect( getShownChoice( [ empty ], 'color' ) ).toBe( 'a' );
		expect(
			getShownChoice(
				[ setBlockOption( {}, 'color', { ...option, default: 'b' } ) ],
				'color'
			)
		).toBe( 'b' );
		expect( getShownChoice( [ empty ], 'color', 'b' ) ).toBe( 'b' );
		expect( getShownChoice( [ block ], 'color', 'violet' ) ).toBe( 'grey' );
	} );
} );

describe( 'setBlockOption', () => {
	it( 'removes metadata that is left empty', () => {
		const attributes = setBlockOption( {}, 'color', {
			choices: [ { value: 'a' } ],
		} );
		expect( setBlockOption( attributes, 'color' ).metadata ).toBe(
			undefined
		);
	} );
} );

describe( 'getCanDiffer', () => {
	afterEach( () => {
		unregisterBlockType( 'core/static' );
		unregisterBlockType( 'core/dynamic' );
	} );

	it( 'follows what the server can change', () => {
		const attributes = {
			text: { type: 'string', role: 'content' },
			columns: { type: 'number' },
		} as const;
		const settings = { apiVersion: 3, title: 'Test', attributes };
		registerBlockType( 'core/static', {
			...settings,
			save: () => createElement( 'p' ),
		} as any );
		registerBlockType( 'core/dynamic', settings as any );

		const allowed = ( name: string ) =>
			[ 'text', 'columns', 'style', 'metadata' ].filter(
				getCanDiffer( name, {} )
			);
		expect( allowed( 'core/static' ) ).toEqual( [ 'style' ] );
		expect( allowed( 'core/dynamic' ) ).toEqual( [ 'columns', 'style' ] );
	} );
} );

it( 'leaves out blocks that do not belong to the pattern', () => {
	const create = (
		name: string,
		innerBlocks: any[] = [],
		metadata = {}
	): any => ( { name, attributes: { metadata }, innerBlocks } );
	const blocks = getPatternBlocks( [
		create( 'core/group', [
			create( 'core/buttons', [ create( 'core/button' ) ], {
				name: 'Buttons',
				slot: { type: 'free' },
			} ),
			create( 'core/block', [ create( 'core/heading' ) ] ),
			create( 'core/paragraph' ),
		] ),
	] );
	expect( blocks.map( ( { name } ) => name ) ).toEqual( [
		'core/group',
		'core/buttons',
		'core/block',
		'core/paragraph',
	] );
} );

it( 'creates names that are not taken', () => {
	expect( getUniqueSlug( 'Dark Blue', [], 'choice' ) ).toBe( 'dark-blue' );
	expect( getUniqueSlug( 'Blue', [ 'blue', 'blue-2' ], 'choice' ) ).toBe(
		'blue-3'
	);
	expect( getUniqueSlug( '!?', [], 'choice' ) ).toBe( 'choice' );
} );
