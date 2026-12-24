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
	getOverridableBlocks,
	getPatternOptions,
	getSlotOverrides,
	getSlotsOutsideLimits,
	hasPatternCategories,
} from '../instance';
import { addSharedOptions, getSharingSlots } from '../shared-options';

const PATTERN = `<!-- wp:box {"color":"white","backgroundColor":"base","metadata":{"options":{"tone":{"label":"Tone","choices":[{"value":"light","label":"Light"},{"value":"dark","label":"Dark","attributes":{"backgroundColor":"contrast","color":null}}]}}}} -->
<!-- wp:label {"text":"Label","metadata":{"options":{"label":{"choices":[{"value":"show"},{"value":"hide","hidden":true}]}}}} /-->

<!-- wp:box {"metadata":{"name":"Cards","slot":{"type":"free"}}} -->
<!-- wp:label {"text":"Default","metadata":{"options":{"ignored":{"choices":[{"value":"a"}]}}}} /-->
<!-- /wp:box -->

<!-- wp:box {"metadata":{"name":"Box","slot":{"type":"free","name":"More"}}} /-->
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
			slot?: { name?: string };
			name: string;
		};
		return {
			...block,
			innerBlocks: slot
				? callback( block.innerBlocks, slot.name ?? name )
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
				options: { type: 'object' },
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

	it( 'treats a block style like a color', () => {
		const getTone = ( className: string ) =>
			getPatternOptions(
				parse(
					`<!-- wp:box {"className":"wide is-style-section-1","metadata":{"options":{"tone":{"choices":[{"value":"light"},{"value":"dark","attributes":{"className":"${ className }"}}]}}}} /-->`
				)
			)[ 0 ];
		const tone = getTone( 'wide is-style-section-5' );
		expect( tone.isColor ).toBe( true );
		expect( tone.choices.map( ( { style } ) => style ) ).toEqual( [
			{ blockName: 'core/box', name: 'section-1' },
			{ blockName: 'core/box', name: 'section-5' },
		] );
		expect( getTone( 'is-style-section-5' ).isColor ).toBe( false );
	} );

	it.each( [
		[ 'have no attributes', '', {} ],
		[
			'keep the color of the block',
			'"backgroundColor":"base",',
			{ className: 'is-style-large' },
		],
		[
			'only change the text',
			'"backgroundColor":"base",',
			{ textColor: 'contrast' },
		],
	] )(
		'does not treat choices like colors when they %s',
		( _, color, attributes ) => {
			const [ size ] = getPatternOptions(
				parse(
					`<!-- wp:box {${ color }"metadata":{"options":{"size":{"choices":[{"value":"small"},{"value":"large","attributes":${ JSON.stringify(
						attributes
					) }}]}}}} /-->`
				)
			);
			expect( size.isColor ).toBe( false );
		}
	);

	it( 'falls back to the first choice for a value that is gone', () => {
		const [ tone ] = getPatternOptions( pattern );
		expect( getOptionValue( tone, { tone: 'pink' } ) ).toBe( 'light' );
		expect( getOptionValue( tone, { tone: 'dark' } ) ).toBe( 'dark' );
	} );

	it( 'keeps the blocks when the instance changes nothing', () => {
		expect(
			applyPatternInstance( pattern, { options: { tone: 'light' } } )
		).toBe( pattern );
	} );

	it( 'applies the chosen options', () => {
		const [ box ] = applyPatternInstance( pattern, {
			options: { tone: 'dark', label: 'hide' },
		} );
		expect( box.clientId ).toBe( pattern[ 0 ].clientId );
		expect( box.attributes.backgroundColor ).toBe( 'contrast' );
		expect( box.attributes ).not.toHaveProperty( 'color' );
		expect( texts( [ box ] ) ).toEqual( [ 'Default' ] );
	} );

	it( 'uses another default than the first choice', () => {
		const [ option ] = getPatternOptions(
			parse(
				'<!-- wp:label {"metadata":{"options":{"size":{"default":"m","choices":[{"value":"s"},{"value":"m"}]}}}} /-->'
			)
		);
		expect( getOptionValue( option ) ).toBe( 'm' );
		expect( getOptionValue( option, { size: 'gone' } ) ).toBe( 'm' );
		expect( getOptionValue( option, { size: 's' } ) ).toBe( 's' );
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
			texts( createPatternInstance().getBlocks( pattern, saved ) )
		).toEqual( [ 'Label', 'Mine' ] );
	} );

	it( 'returns the changed blocks when the change comes back', () => {
		const instance = createPatternInstance();
		const changed = edit(
			instance.getBlocks( pattern ),
			setText( 'Mine' )
		);
		const saved = instance.change( changed, true );
		expect( instance.getBlocks( pattern, saved ) ).toBe( changed );
	} );

	it( 'keeps the client IDs in an undo', () => {
		const instance = createPatternInstance();
		const one = edit( instance.getBlocks( pattern ), setText( 'One' ) );
		const savedOne = instance.change( one, true );
		instance.getBlocks( pattern, savedOne );
		instance.change( edit( one, setText( 'Two' ) ), true );

		const undone = instance.getBlocks( pattern, savedOne );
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

	it.each( [
		[
			'a block',
			'<!-- wp:label {"text":"First"} /-->',
			{
				allowedBlocks: [ 'core/label' ],
				item: expect.objectContaining( {
					attributes: { text: 'First' },
				} ),
			},
		],
		[
			'a pattern from code',
			'<!-- wp:block {"ref":"theme/card"} /-->',
			{ allowedPatterns: [ 'theme/card' ] },
		],
	] )( 'repeats the first item of the pattern: %s', ( _, item, expected ) => {
		const define = ( slot: object ) =>
			parse(
				`<!-- wp:box ${ JSON.stringify( {
					metadata: { name: 'Items', slot },
				} ) } -->${ item }<!-- /wp:box -->`
			);
		const getSlot = ( blocks: Block[] ) =>
			(
				applyPatternInstance( blocks, { slots: { Items: [] } } )[ 0 ]
					.attributes.metadata as { slot: object }
			 ).slot;

		const slot = { type: 'repeat', min: 0 };
		expect( getSlot( define( slot ) ) ).toEqual( { ...slot, ...expected } );

		// A list says it better.
		const listed = { ...slot, allowedBlocks: [ 'core/box' ] };
		expect( getSlot( define( listed ) ) ).toEqual( listed );
	} );

	it( 'finds the slots that are outside of their limits', () => {
		const [ box ] = parse(
			'<!-- wp:box --><!-- wp:box {"metadata":{"name":"Items","slot":{"type":"repeat","min":2,"max":3}}} /--><!-- /wp:box -->'
		);
		const { innerBlocks: labels } = parse(
			`<!-- wp:box -->${ '<!-- wp:label /-->'.repeat( 4 ) }<!-- /wp:box -->`
		)[ 0 ];
		const check = ( count: number ) =>
			getSlotsOutsideLimits(
				applyPatternInstance( [ box ], {
					slots: { Items: labels.slice( 0, count ) },
				} )
			);
		expect( check( 1 ) ).toEqual( [ { name: 'Items', min: 2 } ] );
		expect( check( 2 ) ).toEqual( [] );
		expect( check( 4 ) ).toEqual( [ { name: 'Items', max: 3 } ] );
	} );

	it( 'accepts that an optional slot is empty', () => {
		const [ box ] = parse(
			'<!-- wp:box {"metadata":{"name":"Items","slot":{"type":"repeat","min":2,"optional":true}}} --><!-- wp:label /--><!-- /wp:box -->'
		);
		const check = ( items: Block[] ) =>
			getSlotsOutsideLimits(
				applyPatternInstance( [ box ], { slots: { Items: items } } )
			);
		expect( check( [] ) ).toEqual( [] );
		expect( check( box.innerBlocks ) ).toEqual( [
			{ name: 'Items', min: 2 },
		] );
	} );

	it( 'replaces pattern categories with the patterns in them', () => {
		const blocks = parse(
			'<!-- wp:box {"metadata":{"name":"Items","slot":{"type":"repeat","allowedPatterns":["theme/quote"],"allowedPatternCategories":["cards"]}}} --><!-- wp:label /--><!-- /wp:box -->'
		);
		expect( hasPatternCategories( pattern ) ).toBe( false );
		expect( hasPatternCategories( blocks ) ).toBe( true );

		const [ { attributes } ] = applyPatternInstance( blocks, {
			patterns: [
				{ name: 'theme/card', categories: [ 'cards', 'featured' ] },
				{ name: 'theme/hero', categories: [ 'featured' ] },
				{ name: 'theme/plain' },
				{ name: 'core/block/4', categories: [ 'cards' ] },
			],
		} );
		expect( attributes.metadata ).toMatchObject( {
			slot: {
				allowedPatterns: [
					'theme/quote',
					'theme/card',
					'core/block/4',
				],
			},
		} );
		expect( attributes.metadata ).not.toHaveProperty(
			'slot.allowedBlocks'
		);
	} );

	it( 'gives items in a slot their own content instead of overrides', () => {
		const OVERRIDES =
			'"bindings":{"__default":{"source":"core/pattern-overrides"}}';
		const blocks = parse(
			`<!-- wp:label {"metadata":{"name":"Title",${ OVERRIDES }}} /--><!-- wp:box {"metadata":{"name":"Items","slot":{"type":"repeat"}}} --><!-- wp:label {"text":"Default","metadata":{"name":"Text",${ OVERRIDES }}} /--><!-- /wp:box -->`
		);
		expect(
			getSlotOverrides( blocks, { Title: { text: 'A' } } )
		).toBeUndefined();

		const slotOverrides = getSlotOverrides( blocks, {
			Title: { text: 'A' },
			Text: { text: 'Mine' },
		} );
		const instance = createPatternInstance();
		const own = instance.getBlocks( blocks, undefined, { slotOverrides } );
		expect( own[ 0 ] ).toBe( blocks[ 0 ] );
		expect( own[ 1 ].innerBlocks[ 0 ].attributes ).toEqual( {
			text: 'Mine',
			metadata: { name: 'Text' },
		} );
		// A button adds the default, not what the instance has.
		expect( ( own[ 1 ].attributes.metadata as any ).slot.item ).toEqual(
			expect.objectContaining( {
				attributes: { text: 'Default', metadata: { name: 'Text' } },
			} )
		);

		// Someone pastes a block with overrides.
		const [ pasted ] = getOverridableBlocks( blocks );
		const saved = instance.change(
			edit( own, () => [ pasted.block ] ),
			true
		);
		expect( saved ).not.toContain( 'pattern-overrides' );
		expect(
			instance.getBlocks( blocks, saved, { slotOverrides } )[ 1 ]
				.innerBlocks[ 0 ].attributes.metadata
		).toEqual( { name: 'Title' } );

		// The reset of an instance.
		expect( texts( [ instance.getBlocks( blocks )[ 1 ] ] ) ).toEqual( [
			'Default',
		] );
	} );

	describe( 'shared options', () => {
		const CARD = `<!-- wp:box {"metadata":{"options":{"tone":{"label":"Tone","choices":[{"value":"light"},{"value":"dark"}]},"size":{"choices":[{"value":"small"}]}}}} /-->`;
		const NUMBER = `<!-- wp:box {"metadata":{"options":{"tone":{"label":"Color","choices":[{"value":"dark"},{"value":"pink"}]}}}} /-->`;
		let cards: Block[];

		beforeAll( () => {
			cards = parse(
				`<!-- wp:box {"metadata":{"name":"Cards","slot":{"type":"repeat","sharedOptions":["tone"]}}} --><!-- wp:block {"ref":"theme/card","options":{"tone":"dark"}} /--><!-- /wp:box -->`
			);
		} );

		const getShared = ( options?: Record< string, string > ) =>
			(
				applyPatternInstance( cards, {
					options,
					slots: { Cards: [] },
				} )[ 0 ].attributes.metadata as any
			 ).slot.sharedOptions;

		it( 'are like the first pattern in the slot by default', () => {
			expect( getShared() ).toEqual( { tone: 'dark' } );
			expect( getShared( { tone: 'light', size: 'x' } ) ).toEqual( {
				tone: 'light',
			} );
		} );

		it( 'have the choices of all patterns in the slot', () => {
			const slots = getSharingSlots( cards, {
				Cards: parse( '<!-- wp:block {"ref":"theme/number"} /-->' ),
			} );
			expect( slots ).toEqual( [
				{
					names: [ 'tone' ],
					refs: [ 'theme/number', 'theme/card' ],
					defaults: { tone: 'dark' },
				},
			] );

			const [ tone, ...others ] = addSharedOptions(
				[],
				slots,
				new Map( [
					[ 'theme/card', parse( CARD ) ],
					[ 'theme/number', parse( NUMBER ) ],
				] )
			);
			expect( others ).toEqual( [] );
			expect( tone.label ).toBe( 'Color' );
			expect( tone.choices.map( ( { value } ) => value ) ).toEqual( [
				'dark',
				'pink',
				'light',
			] );
			expect( getOptionValue( tone ) ).toBe( 'dark' );
			expect( getOptionValue( tone, { tone: 'light' } ) ).toBe( 'light' );
		} );

		it( 'leave an option of the pattern itself alone', () => {
			const [ own ] = getPatternOptions( parse( CARD ) );
			expect(
				addSharedOptions(
					[ own ],
					getSharingSlots( cards, {} ),
					new Map( [ [ 'theme/card', parse( NUMBER ) ] ] )
				)
			).toEqual( [ own ] );
		} );
	} );
} );
