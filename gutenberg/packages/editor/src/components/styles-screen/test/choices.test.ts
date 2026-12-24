import { describe, expect, it } from 'vitest';
import { applyChoice, getChoices, getCurrentChoice } from '../choices';

const palette = ( base: string, contrast: string ) => ( {
	color: {
		palette: {
			theme: [
				{ slug: 'base', color: base },
				{ slug: 'contrast', color: contrast },
			],
		},
	},
} );
const theme = {
	settings: {
		...palette( '#fff', '#111' ),
		typography: {
			fontFamilies: {
				theme: [
					{ slug: 'sans', fontFamily: 'Manrope, sans-serif' },
					{ slug: 'serif', fontFamily: 'Literata, serif' },
				],
			},
		},
	},
	styles: {
		color: {
			background: 'var:preset|color|base',
			text: 'var(--wp--preset--color--contrast)',
		},
		typography: { fontFamily: 'var:preset|font-family|sans' },
	},
};
const evening = {
	title: 'Evening',
	settings: palette( '#1b1b1b', '#f0f0f0' ),
	styles: { elements: { button: { color: { text: '#000' } } } },
};
const serif = {
	title: 'Literata',
	styles: {
		elements: {
			heading: {
				typography: { fontFamily: 'var:preset|font-family|serif' },
			},
		},
	},
};
const whole = {
	title: 'Whole',
	settings: palette( 'pink', 'red' ),
	styles: { ...serif.styles, spacing: { blockGap: '2em' } },
};

describe( 'getChoices()', () => {
	it( 'has the theme first, and the variations with only colors or fonts', () => {
		const variations = [ evening, serif, whole ];
		expect(
			getChoices( 'colors', variations, theme ).map(
				( { title, swatches } ) => [ title, swatches ]
			)
		).toEqual( [
			[ null, [ '#fff', '#111' ] ],
			[ 'Evening', [ '#1b1b1b', '#f0f0f0' ] ],
		] );
		expect(
			getChoices( 'fonts', variations, theme ).map(
				( { title, fonts } ) => [ title, fonts ]
			)
		).toEqual( [
			[ null, [ 'Manrope, sans-serif', 'Manrope, sans-serif' ] ],
			[ 'Literata', [ 'Literata, serif', 'Manrope, sans-serif' ] ],
		] );
	} );

	it( 'takes the colors out of whole variations when a theme only has those', () => {
		const choices = getChoices( 'colors', [ whole, whole ], theme );
		expect( choices.map( ( { title } ) => title ) ).toEqual( [
			null,
			'Whole',
		] );
		expect( choices[ 1 ].config.styles ).toEqual( {} );
	} );

	it( 'has no list when there is nothing to pick', () => {
		expect( getChoices( 'colors', [ serif ], theme ) ).toEqual( [] );
	} );
} );

describe( 'applyChoice()', () => {
	it( 'keeps everything that is not a color', () => {
		const choices = getChoices( 'colors', [ evening ], theme );
		const user = {
			id: 5,
			// PHP has an empty object as a list.
			settings: [],
			styles: {
				...serif.styles,
				color: { background: 'red' },
				spacing: { blockGap: '1em' },
			},
		};
		expect( getCurrentChoice( 'colors', choices, user ) ).toBe( -1 );

		const changed = applyChoice( 'colors', choices[ 1 ], user );
		expect( getCurrentChoice( 'colors', choices, changed ) ).toBe( 1 );
		expect( changed ).toEqual( {
			id: 5,
			settings: evening.settings,
			styles: {
				elements: {
					...serif.styles.elements,
					...evening.styles.elements,
				},
				spacing: { blockGap: '1em' },
			},
		} );

		// Colors that someone added are not a part of the choice.
		const added = {
			color: { palette: { custom: [ { slug: 'mine', color: 'teal' } ] } },
		};
		const withAdded = applyChoice( 'colors', choices[ 1 ], {
			settings: added,
		} );
		expect( getCurrentChoice( 'colors', choices, withAdded ) ).toBe( 1 );
		expect( withAdded.settings ).toEqual( {
			color: {
				palette: {
					...evening.settings.color.palette,
					...added.color.palette,
				},
			},
		} );
		expect(
			applyChoice( 'colors', choices[ 0 ], withAdded ).settings
		).toEqual( added );

		const back = applyChoice( 'colors', choices[ 0 ], changed );
		expect( getCurrentChoice( 'colors', choices, back ) ).toBe( 0 );
		expect( back.settings ).toEqual( {} );
		expect( back.styles ).toEqual( {
			...serif.styles,
			spacing: { blockGap: '1em' },
		} );
	} );
} );
