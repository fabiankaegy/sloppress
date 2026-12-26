import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import { getBlockForms, getDisplayAs, setSizeOfForm } from '../display-as';

// The same cases as in `tests/phpunit/tests/block-supports/displayAs.php`.
describe( 'Forms of a block', () => {
	const NAME = 'tests/filters';
	const settings = {
		mobile: '500px',
		narrow: { max: '20rem', container: true },
	};
	const other = { displayAs: 'behind-a-tab' };
	const onMobile = { form: 'open', sizes: { '@mobile': 'behind-a-tab' } };

	beforeAll( () => {
		registerBlockType( NAME, {
			apiVersion: 3,
			title: 'Filters',
			category: 'text',
			attributes: {},
			supports: {
				displayAs: {
					open: { label: 'Next to the list' },
					'behind-a-tab': {},
					'a}b': {},
				},
			},
			save: () => null,
		} as never );
	} );
	afterAll( () => {
		unregisterBlockType( NAME );
	} );

	it( 'reads the names and the labels', () => {
		expect( getBlockForms( NAME ) ).toEqual( [
			{ name: 'open', label: 'Next to the list' },
			{ name: 'behind-a-tab', label: 'Behind a tab' },
		] );
		expect( getBlockForms( 'tests/unknown' ) ).toEqual( [] );
	} );

	describe( 'from a size on', () => {
		const FORMS = [
			{ name: 'open', label: 'Open' },
			{ name: 'button', label: 'Behind a button' },
		];
		const sizes = {
			mobile: '500px',
			tablet: '900px',
			narrow: { max: '400px', container: true },
		};
		const button = { displayAs: 'button' };
		const open = { displayAs: 'open' };
		const style = { '@mobile': { ...button, color: { text: 'red' } } };

		it.each( [
			[
				'replaces the size, and keeps other styles',
				'@tablet',
				undefined,
				{ '@mobile': { color: { text: 'red' } }, '@tablet': button },
			],
			[
				'follows the theme without a choice',
				undefined,
				'@mobile',
				{ '@mobile': { color: { text: 'red' } } },
			],
			[
				'turns off a larger size of the theme',
				'@mobile',
				'@tablet',
				{ ...style, '@tablet': open },
			],
			[
				'keeps a smaller size of the theme',
				'@tablet',
				'@mobile',
				{ '@mobile': { color: { text: 'red' } }, '@tablet': button },
			],
			[
				'turns off a screen for a space',
				'@narrow',
				'@tablet',
				{
					'@mobile': { color: { text: 'red' } },
					'@tablet': open,
					'@narrow': button,
				},
			],
			[
				'never',
				'never',
				'@mobile',
				{ '@mobile': { ...open, color: { text: 'red' } } },
			],
		] )( '%s', ( _name, size, themeSize, expected ) => {
			expect(
				setSizeOfForm( FORMS, 'button', style, size, themeSize, sizes )
			).toEqual( expected );
		} );
	} );

	it.each( [
		[ 'nothing', undefined, undefined, null ],
		[ 'the default', undefined, { displayAs: 'open' }, null ],
		[
			'a form that does not exist',
			undefined,
			{ '@mobile': { displayAs: 'closed' } },
			null,
		],
		[ 'on a phone', undefined, { '@mobile': other }, onMobile ],
		[
			'on a phone, for all of them',
			{ '@mobile': other },
			undefined,
			onMobile,
		],
		[
			'not for this one',
			{ '@mobile': other },
			{ '@mobile': { displayAs: 'open' } },
			null,
		],
		[ 'always', undefined, other, { form: 'behind-a-tab', sizes: {} } ],
		[
			'in a narrow space',
			undefined,
			{ '@narrow': other },
			{ form: 'open', sizes: { '@narrow': 'behind-a-tab' } },
		],
	] )( 'finds the form: %s', ( _name, ofTheme, style, expected ) => {
		expect( getDisplayAs( NAME, [ ofTheme, style ], settings ) ).toEqual(
			expected
		);
	} );
} );
