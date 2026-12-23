import { describe, expect, it } from 'vitest';
import type { Post, Taxonomy } from '@wordpress/core-data';
import { getMissingTerms, getTaxonomyFields } from '../taxonomy-fields';

const taxonomies = [
	{ slug: 'category', name: 'Categories', rest_base: 'categories' },
	{ slug: 'post_tag', name: 'Tags', rest_base: 'tags' },
] as Taxonomy[];

const posts = [
	{ id: 1, categories: [ 3, 4 ], tags: [] },
	{ id: 2, categories: [ 3 ], tags: [ 8 ] },
	{ id: 3 },
] as unknown as Post[];

describe( 'getMissingTerms', () => {
	it( 'returns each term without a known name once', () => {
		expect( getMissingTerms( posts, taxonomies, {} ) ).toEqual( {
			categories: [ 3, 4 ],
			tags: [ 8 ],
		} );
	} );

	it( 'leaves out the terms that are known, also without a name', () => {
		expect(
			getMissingTerms( posts, taxonomies, {
				categories: { 3: 'Tea', 4: '' },
				tags: { 8: 'hot' },
			} )
		).toEqual( {} );
	} );
} );

describe( 'getTaxonomyFields', () => {
	it( 'lists the names of the terms in alphabetical order', () => {
		const [ categories, tags ] = getTaxonomyFields(
			taxonomies,
			{
				categories: { 3: 'Tea &amp; milk', 4: 'Coffee' },
				tags: {},
			},
			[]
		);
		const render = ( field: typeof categories, item: Post ) =>
			( field.render as any )( { item } );

		expect( render( categories, posts[ 0 ] ) ).toBe( 'Coffee, Tea & milk' );
		expect( render( tags, posts[ 1 ] ) ).toBe( '' );
		expect( render( tags, posts[ 2 ] ) ).toBe( '' );
	} );

	it( 'only filters by the taxonomies that the screen allows', () => {
		const [ categories, tags ] = getTaxonomyFields( taxonomies, {}, [
			'tags',
		] );

		expect( categories.filterBy ).toBe( false );
		expect( tags.filterBy ).toBeTruthy();
	} );
} );
