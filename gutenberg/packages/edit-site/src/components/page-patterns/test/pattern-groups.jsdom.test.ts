import { describe, expect, it } from 'vitest';
import { sortPatterns } from '../pattern-groups';
import { PATTERN_TYPES } from '../../../utils/constants';

describe( 'sortPatterns', () => {
	const type = PATTERN_TYPES.theme;
	const categories = [
		{ name: 'text', label: 'Text' },
		{ name: 'about', label: 'About' },
	];

	it( 'lists patterns in the order of the inserter', () => {
		const patterns = [
			{
				name: 'header',
				blockTypes: [ 'core/template-part/header' ],
				categories: [ 'text' ],
			},
			{
				name: 'footer',
				blockTypes: [ 'core/template-part/footer' ],
				categories: [ 'about' ],
			},
			{ name: 'page', blockTypes: [ 'core/post-content' ] },
			{ name: 'other', categories: [ 'unknown' ] },
			{ name: 'text', categories: [ 'text' ] },
			{ name: 'both', categories: [ 'text', 'about' ] },
			{ name: 'about', categories: [ 'about' ] },
			{ name: 'component', synced: true, categories: [ 'text' ] },
		].map( ( pattern ) => ( { ...pattern, type } ) );

		expect(
			sortPatterns( patterns, categories ).map( ( { name } ) => name )
		).toEqual( [
			'component',
			'both',
			'about',
			'text',
			'other',
			'page',
			'footer',
			'header',
		] );
	} );

	it( 'keeps the order while categories load', () => {
		const patterns = [
			{ name: 'b', type, categories: [ 'text' ] },
			{ name: 'a', type, categories: [ 'about' ] },
		];
		expect( sortPatterns( patterns, undefined ) ).toEqual( patterns );
	} );
} );
