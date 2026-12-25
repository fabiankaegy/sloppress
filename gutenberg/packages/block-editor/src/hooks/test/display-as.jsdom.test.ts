import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import { getBlockForms, getDisplayAs } from '../display-as';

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
