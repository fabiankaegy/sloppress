import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	registerBlockType,
	unregisterBlockType,
	getBlockTypes,
} from '@wordpress/blocks';
import { searchPatterns } from '../search';
import type { PatternSearchFields } from '../search';

const pattern = ( fields: PatternSearchFields ) => fields;

const HERO = pattern( {
	title: 'Hero',
	name: 'acme/hero-centered',
	categories: [ 'Banners' ],
	content:
		'<!-- wp:heading {"className":"secret"} --><h2 class="wp-block-heading">Opening hours</h2><!-- /wp:heading -->',
} );
const QUOTE = pattern( {
	title: 'Praise from readers',
	name: 'acme/praise',
	keywords: [ 'testimonial' ],
	categories: [ 'Social proof' ],
	content:
		'<!-- wp:quote --><blockquote class="wp-block-quote">We started on Monday.</blockquote><!-- /wp:quote -->',
} );
const NEWS = pattern( {
	title: 'Newsletter with a hero image',
	name: 'acme/news',
	categories: [ 'Call to action' ],
	description: 'Asks readers to sign up.',
	content: '<!-- wp:paragraph --><p>Quote us.</p><!-- /wp:paragraph -->',
} );
const PATTERNS = [ NEWS, QUOTE, HERO ];

const search = ( value: string ) =>
	searchPatterns( PATTERNS, value, ( fields ) => fields );

describe( 'searchPatterns', () => {
	beforeAll( () => {
		for ( const title of [ 'Heading', 'Paragraph', 'Quote' ] ) {
			registerBlockType( `core/${ title.toLowerCase() }`, {
				apiVersion: 3,
				title,
				attributes: {},
				save: () => null,
			} );
		}
	} );
	afterAll( () => {
		getBlockTypes().forEach( ( { name } ) => unregisterBlockType( name ) );
	} );

	it( 'returns everything without a search', () => {
		expect( search( ' ' ) ).toBe( PATTERNS );
	} );

	it( 'has the best title first', () => {
		expect( search( 'hero' ) ).toEqual( [ HERO, NEWS ] );
	} );

	it( 'finds categories and keywords', () => {
		expect( search( 'banner' ) ).toEqual( [ HERO ] );
		expect( search( 'testimonial' ) ).toEqual( [ QUOTE ] );
	} );

	it( 'finds the blocks of a pattern before a word in its text', () => {
		expect( search( 'quote' ) ).toEqual( [ QUOTE, NEWS ] );
	} );

	it( 'finds text by the start of a word', () => {
		expect( search( 'opening' ) ).toEqual( [ HERO ] );
		// In the middle of "started".
		expect( search( 'art' ) ).toEqual( [] );
	} );

	it( 'does not search in the markup', () => {
		expect( search( 'secret' ) ).toEqual( [] );
		expect( search( 'blockquote' ) ).toEqual( [] );
	} );

	it( 'combines words from different places', () => {
		expect( search( 'heading banners hours' ) ).toEqual( [ HERO ] );
	} );

	it( 'finds the theme or plugin', () => {
		expect( search( 'acme' ) ).toEqual( PATTERNS );
	} );

	it.each( [ 'tesimonial', 'testiminial', 'testtimonial', 'etstimonial' ] )(
		'forgives a typo after the first letter: %s',
		( value ) => {
			expect( search( value ) ).toEqual(
				value.startsWith( 't' ) ? [ QUOTE ] : []
			);
		}
	);

	it( 'forgives swapped letters', () => {
		expect( search( 'bnaners' ) ).toEqual( [ HERO ] );
	} );
} );
