import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import {
	collapsePresets,
	expandPatternPresets,
	expandPresets,
} from '../pattern-option-presets';
import {
	applyChanges,
	getBlockOptions,
	getShownChoice,
	setBlockOption,
	setDefaultChoice,
	showChoice,
} from '../pattern-options';

const presets = {
	backgrounds: {
		label: 'Background',
		choices: [
			{ value: 'none', label: 'None' },
			{
				value: 'violet',
				label: 'Violet',
				attributes: { className: 'is-style-section-4 is-dark' },
			},
			{
				value: 'image',
				label: 'Image',
				attributes: { style: { background: { size: 'cover' } } },
			},
		],
	},
};

const block = {
	className: 'card is-style-section-1',
	style: { border: { radius: '4px' } },
	metadata: { name: 'Card', options: { color: { preset: 'backgrounds' } } },
};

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

const LOOKS = {
	none: { className: 'card', style: { border: { radius: '4px' } } },
	violet: {
		className: 'card is-style-section-4 is-dark',
		style: { border: { radius: '4px' } },
	},
	image: {
		className: 'card',
		style: { border: { radius: '4px' }, background: { size: 'cover' } },
	},
};

describe( 'pattern option presets', () => {
	beforeEach( () => {
		registerBlockType( 'test/group', {
			apiVersion: 3,
			title: 'Group',
			category: 'design',
			attributes: { metadata: { type: 'object' } },
			save: () => null,
		} as any );
	} );
	afterEach( () => {
		unregisterBlockType( 'test/group' );
	} );

	it( 'has the same choices for every block, whatever it looks like', () => {
		const attributes = expandPresets( block, presets );
		expect( getBlockOptions( attributes ).color.label ).toBe(
			'Background'
		);
		expect( getLooks( attributes ) ).toEqual( LOOKS );
		expect(
			getLooks(
				expandPresets( { ...block, className: 'card' }, presets )
			)
		).toEqual( LOOKS );
		expect(
			getLooks(
				expandPresets(
					{ ...block, className: 'is-dark card' },
					presets
				)
			)
		).toEqual( LOOKS );
	} );

	it( 'only saves the name of the preset', () => {
		const attributes = expandPresets( block, presets );
		expect( collapsePresets( attributes, presets ) ).toEqual( block );

		// Another choice shows while someone edits the pattern.
		const shown = showChoice( attributes, 'color', 'violet' );
		expect( getShownChoice( [ shown ], 'color' ) ).toBe( 'violet' );
		expect( getLooks( shown ) ).toEqual( LOOKS );
		expect( collapsePresets( shown, presets ).metadata ).toEqual(
			block.metadata
		);
	} );

	it( 'saves the label and the default that are different', () => {
		const attributes = expandPresets( block, presets );
		const option = getBlockOptions( attributes ).color;
		const change = ( next: typeof option, from = presets ) =>
			collapsePresets( setBlockOption( attributes, 'color', next ), from )
				.metadata?.options;

		expect( change( { ...option, label: 'Color' } ) ).toEqual( {
			color: { preset: 'backgrounds', label: 'Color' },
		} );
		expect( change( setDefaultChoice( option, 'violet' ) ) ).toEqual( {
			color: { preset: 'backgrounds', default: 'violet' },
		} );
		// The preset has another default than its first choice.
		expect(
			change( setDefaultChoice( option, 'none' ), {
				backgrounds: { ...presets.backgrounds, default: 'violet' },
			} as typeof presets )
		).toEqual( { color: { preset: 'backgrounds', default: 'none' } } );
	} );

	it( 'keeps an option when the theme does not have its preset', () => {
		expect( expandPresets( block, undefined ) ).toBe( block );
		expect( expandPresets( block, {} ) ).toBe( block );
		expect( collapsePresets( block, {} ) ).toBe( block );
		expect( getBlockOptions( block ) ).toEqual( {} );
		expect(
			expandPresets( block, { backgrounds: { choices: 'none' } } as any )
		).toBe( block );
	} );

	it( 'leaves blocks in a slot alone', () => {
		const slot = createBlock(
			'test/group',
			{ metadata: { name: 'Slot', slot: { type: 'free' } } },
			[ createBlock( 'test/group', block ) ]
		);
		const blocks = [ createBlock( 'test/group', {}, [ slot ] ) ];
		expect( expandPatternPresets( blocks, presets ) ).toBe( blocks );

		const outer = [ createBlock( 'test/group', block, [ slot ] ) ];
		const [ expanded ] = expandPatternPresets( outer, presets );
		expect( expanded.clientId ).toBe( outer[ 0 ].clientId );
		expect(
			getBlockOptions( expanded.attributes ).color.choices
		).toHaveLength( 3 );
		expect( expanded.innerBlocks[ 0 ] ).toBe( slot );
	} );
} );
