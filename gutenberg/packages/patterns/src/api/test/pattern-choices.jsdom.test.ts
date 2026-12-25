import { describe, expect, it } from 'vitest';
import type { Block } from '@wordpress/blocks';
import {
	getChoiceAttributes,
	getPatternOptions,
	withAttributes,
} from '../pattern-choices';

const image = {
	clientId: 'image',
	name: 'core/image',
	attributes: {
		metadata: {
			options: {
				image: {
					label: 'Show image',
					choices: [
						{ value: 'show' },
						{ value: 'hide', hidden: true },
					],
				},
			},
		},
	},
	innerBlocks: [],
} as unknown as Block;

const pattern = [
	{
		clientId: 'card',
		name: 'core/group',
		attributes: {
			className: 'plain',
			metadata: {
				options: {
					style: {
						label: 'Style',
						choices: [
							{ value: 'plain', label: 'Plain' },
							{
								value: 'night',
								label: 'Night',
								attributes: { className: 'night' },
							},
						],
					},
				},
			},
		},
		innerBlocks: [ image ],
	},
] as unknown as Block[];

describe( 'getPatternOptions', () => {
	it( 'says what the choices change', () => {
		expect( getPatternOptions( pattern ) ).toMatchObject( [
			{
				name: 'style',
				label: 'Style',
				defaultValue: 'plain',
				shownValue: 'plain',
				clientIds: [ 'card' ],
				choices: [
					{ value: 'plain', hasAttributes: false, hiddenIds: [] },
					{ value: 'night', hasAttributes: true, hiddenIds: [] },
				],
			},
			{
				name: 'image',
				choices: [
					{ value: 'show', hasAttributes: false, hiddenIds: [] },
					{
						value: 'hide',
						hasAttributes: false,
						hiddenIds: [ 'image' ],
					},
				],
			},
		] );
	} );

	it( 'says the same while another choice shows', () => {
		const shown = withAttributes(
			pattern,
			getChoiceAttributes( pattern, { style: 'night' } )
		);
		expect( shown[ 0 ].attributes.className ).toBe( 'night' );
		const [ { shownValue, choices } ] = getPatternOptions( shown );
		expect( shownValue ).toBe( 'night' );
		expect( choices.map( ( { hasAttributes } ) => hasAttributes ) ).toEqual(
			[ false, true ]
		);
		expect(
			withAttributes(
				shown,
				getChoiceAttributes( shown, { style: 'plain' } )
			)
		).toEqual( pattern );
	} );

	it( 'goes back when two options change the same attribute', () => {
		const choices = ( name: string ) => ( {
			choices: [
				{ value: 'none' },
				{ value: name, attributes: { className: `is-${ name }` } },
			],
		} );
		const blocks = [
			{
				...pattern[ 0 ],
				attributes: {
					metadata: {
						options: { a: choices( 'a' ), b: choices( 'b' ) },
					},
				},
				innerBlocks: [],
			},
		] as unknown as Block[];
		const shown = withAttributes(
			blocks,
			getChoiceAttributes( blocks, { a: 'a', b: 'b' } )
		);
		expect( shown[ 0 ].attributes.className ).toBe( 'is-b' );
		expect(
			withAttributes(
				shown,
				getChoiceAttributes( shown, { a: 'none', b: 'none' } )
			)
		).toEqual( blocks );
	} );

	it( 'changes nothing for what shows already', () => {
		expect( getChoiceAttributes( pattern, { style: 'plain' } ) ).toEqual(
			{}
		);
		expect( withAttributes( pattern, {} ) ).toBe( pattern );
	} );
} );
