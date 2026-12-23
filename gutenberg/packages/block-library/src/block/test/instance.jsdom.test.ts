import { beforeAll, afterAll, describe, expect, it } from 'vitest';
import {
	getBlockTypes,
	parse,
	registerBlockType,
	serialize,
	unregisterBlockType,
} from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { RawHTML, createElement } from '@wordpress/element';
import { InnerBlocks } from '@wordpress/block-editor';
import {
	applyPatternInstance,
	createPatternInstance,
	getOptionValue,
	getPatternOptions,
} from '../instance';

const PATTERN = `<!-- wp:box {"color":"white","backgroundColor":"base","metadata":{"options":{"tone":{"label":"Tone","choices":[{"value":"light","label":"Light"},{"value":"dark","label":"Dark","attributes":{"backgroundColor":"contrast","color":null}}]}}}} -->
<!-- wp:label {"text":"Label","metadata":{"options":{"label":{"choices":[{"value":"show"},{"value":"hide","hidden":true}]}}}} /-->

<!-- wp:box {"metadata":{"name":"Cards","slot":{}}} -->
<!-- wp:label {"text":"Default","metadata":{"options":{"ignored":{"choices":[{"value":"a"}]}}}} /-->
<!-- /wp:box -->

<!-- wp:box {"metadata":{"name":"More","slot":true}} /-->
<!-- /wp:box -->`;

const texts = ( blocks: Block[] ): unknown[] =>
	blocks.flatMap( ( { attributes, innerBlocks } ) => [
		...( attributes.text ? [ attributes.text ] : [] ),
		...texts( innerBlocks ),
	] );

// Changes the blocks in the slots, as the editor would.
const edit = (
	blocks: Block[],
	callback: ( innerBlocks: Block[], slotName: string ) => Block[]
): Block[] =>
	blocks.map( ( block ) => {
		const { slot, name } = ( block.attributes.metadata ?? {} ) as {
			slot?: unknown;
			name: string;
		};
		return {
			...block,
			innerBlocks: slot
				? callback( block.innerBlocks, name )
				: edit( block.innerBlocks, callback ),
		};
	} );

const setText = ( text: string ) => ( innerBlocks: Block[] ) =>
	innerBlocks.map( ( block ) => ( {
		...block,
		attributes: { ...block.attributes, text },
	} ) );

describe( 'pattern instances', () => {
	let pattern: Block[];

	beforeAll( () => {
		const settings = { apiVersion: 3, category: 'text' };
		const metadata = { type: 'object' };
		registerBlockType( 'core/box', {
			...settings,
			title: 'Box',
			attributes: {
				metadata,
				color: { type: 'string' },
				backgroundColor: { type: 'string' },
			},
			save: () => createElement( InnerBlocks.Content ),
		} as any );
		registerBlockType( 'core/label', {
			...settings,
			title: 'Text',
			attributes: { metadata, text: { type: 'string' } },
			save: () => null,
		} as any );
		registerBlockType( 'core/slot', {
			...settings,
			title: 'Slot',
			attributes: { name: { type: 'string' } },
			save: () => createElement( InnerBlocks.Content ),
		} as any );
		registerBlockType( 'core/block', {
			...settings,
			title: 'Pattern',
			attributes: {
				ref: { type: 'string' },
				slots: { type: 'string', source: 'raw' },
			},
			save: ( { attributes }: any ) =>
				createElement( RawHTML, null, attributes.slots ),
		} as any );
		pattern = parse( PATTERN );
	} );

	afterAll( () => {
		getBlockTypes().forEach( ( { name } ) => unregisterBlockType( name ) );
	} );

	it( 'collects the options, but not the ones of blocks in a slot', () => {
		expect( getPatternOptions( pattern ) ).toEqual( [
			{
				name: 'tone',
				label: 'Tone',
				isColor: false,
				choices: [
					{
						value: 'light',
						label: 'Light',
						hides: false,
						color: 'base',
					},
					{
						value: 'dark',
						label: 'Dark',
						hides: false,
						color: 'contrast',
					},
				],
			},
			{
				name: 'label',
				label: 'label',
				isColor: false,
				choices: [
					{ value: 'show', label: 'show', hides: false },
					{ value: 'hide', label: 'hide', hides: true },
				],
			},
		] );
	} );

	it( 'falls back to the first choice for a value that is gone', () => {
		const [ tone ] = getPatternOptions( pattern );
		expect( getOptionValue( tone, { tone: 'pink' } ) ).toBe( 'light' );
		expect( getOptionValue( tone, { tone: 'dark' } ) ).toBe( 'dark' );
	} );

	it( 'keeps the blocks when the instance changes nothing', () => {
		expect( applyPatternInstance( pattern, { tone: 'light' }, {} ) ).toBe(
			pattern
		);
	} );

	it( 'applies the chosen options', () => {
		const [ box ] = applyPatternInstance(
			pattern,
			{ tone: 'dark', label: 'hide' },
			{}
		);
		expect( box.clientId ).toBe( pattern[ 0 ].clientId );
		expect( box.attributes.backgroundColor ).toBe( 'contrast' );
		expect( box.attributes ).not.toHaveProperty( 'color' );
		expect( texts( [ box ] ) ).toEqual( [ 'Default' ] );
	} );

	it( 'saves only the slot that changed, and reads it back', () => {
		const instance = createPatternInstance();
		const blocks = instance.getBlocks( pattern );
		const saved = instance.change(
			edit( blocks, setText( 'Mine' ) ),
			true
		);
		expect( saved ).toContain( '<!-- wp:slot {"name":"Cards"} -->' );
		expect( saved ).not.toContain( 'More' );

		expect(
			texts( createPatternInstance().getBlocks( pattern, {}, saved ) )
		).toEqual( [ 'Label', 'Mine' ] );
	} );

	it( 'returns the changed blocks when the change comes back', () => {
		const instance = createPatternInstance();
		const changed = edit(
			instance.getBlocks( pattern ),
			setText( 'Mine' )
		);
		const saved = instance.change( changed, true );
		expect( instance.getBlocks( pattern, undefined, saved ) ).toBe(
			changed
		);
	} );

	it( 'keeps the client IDs in an undo', () => {
		const instance = createPatternInstance();
		const one = edit( instance.getBlocks( pattern ), setText( 'One' ) );
		const savedOne = instance.change( one, true );
		instance.getBlocks( pattern, undefined, savedOne );
		instance.change( edit( one, setText( 'Two' ) ), true );

		const undone = instance.getBlocks( pattern, undefined, savedOne );
		expect( texts( undone ) ).toEqual( [ 'Label', 'One' ] );
		expect( undone[ 0 ].innerBlocks[ 1 ].innerBlocks[ 0 ].clientId ).toBe(
			one[ 0 ].innerBlocks[ 1 ].innerBlocks[ 0 ].clientId
		);
	} );

	it( 'does not save what blocks change by themselves', () => {
		const instance = createPatternInstance();
		const loaded = edit(
			instance.getBlocks( pattern ),
			( innerBlocks, name ) =>
				name === 'More' ? parse( '<!-- wp:label /-->' ) : innerBlocks
		);
		expect( instance.change( loaded, false ) ).toBeUndefined();

		const saved = instance.change(
			edit( loaded, ( innerBlocks, name ) =>
				name === 'Cards' ? [] : innerBlocks
			),
			true
		);
		expect( saved ).toBe( '<!-- wp:slot {"name":"Cards"} /-->' );
	} );

	it( 'keeps slots that the pattern does not have, or that are hidden', () => {
		const instance = createPatternInstance();
		const blocks = instance.getBlocks(
			pattern,
			undefined,
			'<!-- wp:slot {"name":"Gone"} -->\n<!-- wp:label {"text":"Kept"} /-->\n<!-- /wp:slot -->'
		);
		expect(
			instance.change( edit( blocks, setText( 'Mine' ) ), true )
		).toContain( 'Kept' );
	} );

	it( 'parses and serializes an instance without changing it', () => {
		const content =
			'<!-- wp:block {"ref":"theme/cards"} -->\n<!-- wp:slot {"name":"Cards"} -->\n<!-- wp:block {"ref":"theme/card"} -->\n<!-- wp:slot {"name":"Text"} -->\n<!-- wp:html -->\n<pre>One\n\n\nTwo</pre>\n<!-- /wp:html -->\n<!-- /wp:slot -->\n<!-- /wp:block -->\n\n<!-- wp:label /-->\n<!-- /wp:slot -->\n<!-- /wp:block -->';
		const [ block ] = parse( content );
		expect( block.innerBlocks ).toEqual( [] );
		expect( block.isValid ).toBe( true );
		expect( serialize( [ block ] ) ).toBe( content );
	} );
} );
