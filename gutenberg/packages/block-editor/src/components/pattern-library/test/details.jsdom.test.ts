import { describe, expect, it } from 'vitest';
import type { Block } from '@wordpress/blocks';
import { countBlocks, getPatternDetails } from '../details';

const CATEGORIES = [
	{ name: 'components', label: 'Components' },
	{ name: 'about', label: 'About' },
	{ name: 'banner', label: 'Banners' },
];

const block = ( name: string, innerBlocks: Block[] = [] ) =>
	( { name, innerBlocks } ) as Block;

describe( 'getPatternDetails', () => {
	it( 'lists what is known about a pattern from a theme', () => {
		expect(
			getPatternDetails(
				{
					name: 'theme/hero',
					content: '',
					source: 'theme',
					// The group of components is not a category, and one that
					// is not registered has no label.
					categories: [ 'banner', 'about', 'components', 'gone' ],
					keywords: [ 'hero', 'intro' ],
				},
				CATEGORIES
			)
		).toEqual( [
			[ 'Categories', 'About, Banners' ],
			[ 'Source', 'Theme' ],
			[ 'Keywords', 'hero, intro' ],
			[ 'Name', 'theme/hero' ],
		] );
	} );

	it( 'shows when a user pattern changed, and not its number', () => {
		expect(
			getPatternDetails(
				{
					name: 'core/block/12',
					id: 12,
					type: 'user',
					content: '',
					keywords: [],
					modified: '2026-12-03T10:00:00',
				},
				CATEGORIES
			)
		).toEqual( [
			[ 'Source', 'This site' ],
			[ 'Last modified', 'December 3, 2026' ],
		] );
	} );
} );

describe( 'countBlocks', () => {
	it( 'counts nested blocks by their type', () => {
		expect( [
			...countBlocks( [
				block( 'core/group', [
					block( 'core/heading' ),
					block( 'core/paragraph' ),
				] ),
				block( 'core/paragraph' ),
			] ),
		] ).toEqual( [
			[ 'core/group', 1 ],
			[ 'core/heading', 1 ],
			[ 'core/paragraph', 2 ],
		] );
	} );
} );
