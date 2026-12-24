import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import {
	getPatternBlocks,
	getPatternGroups,
	getPreviewBlocks,
	getPreviewStyles,
	hasOwnSpace,
} from '../groups';
import type { ParsedBlockPattern } from '../../../store/types';

const pattern = (
	name: string,
	props: Partial< ParsedBlockPattern > = {}
): ParsedBlockPattern => ( {
	name,
	title: name,
	content: '',
	blocks: [],
	...props,
} );

const CATEGORIES = [
	{ name: 'components', label: 'Components' },
	{ name: 'header', label: 'Headers' },
	{ name: 'banner', label: 'Banners' },
	{ name: 'about', label: 'About' },
];

const summarize = ( patterns: ParsedBlockPattern[] ) =>
	getPatternGroups( patterns, CATEGORIES ).map(
		( { kind, label, patterns: listed } ) => [
			kind,
			label,
			listed.map( ( { name } ) => name ),
		]
	);

describe( 'getPatternGroups', () => {
	it( 'lists components and pages first, then categories, then site parts', () => {
		expect(
			summarize( [
				pattern( 'header', {
					categories: [ 'header' ],
					blockTypes: [ 'core/template-part/header' ],
				} ),
				pattern( 'hero', { categories: [ 'banner', 'about' ] } ),
				pattern( 'landing', {
					categories: [ 'banner' ],
					blockTypes: [ 'core/post-content' ],
				} ),
				pattern( 'card', {
					categories: [ 'components', 'about' ],
					synced: true,
				} ),
				pattern( 'loose' ),
			] )
		).toEqual( [
			[ 'component', 'Components', [ 'card' ] ],
			[ 'page', 'Pages', [ 'landing' ] ],
			[ 'section', 'About', [ 'hero', 'card' ] ],
			[ 'section', 'Banners', [ 'hero' ] ],
			[ 'section', 'Uncategorized', [ 'loose' ] ],
			[ 'part', 'Headers', [ 'header' ] ],
		] );
	} );

	it( 'treats synced user patterns as components, wherever they are filed', () => {
		expect(
			summarize( [
				pattern( 'synced', { type: 'user', id: 1, syncStatus: '' } ),
				pattern( 'copied', {
					type: 'user',
					id: 2,
					syncStatus: 'unsynced',
				} ),
			] )
		).toEqual( [
			[ 'component', 'Components', [ 'synced' ] ],
			[ 'section', 'Uncategorized', [ 'copied' ] ],
		] );
	} );
} );

describe( 'the blocks of a pattern', () => {
	beforeAll( () => {
		registerBlockType( 'core/block', {
			apiVersion: 3,
			title: 'Pattern',
			category: 'reusable',
			attributes: {
				ref: { type: [ 'number', 'string' ] },
				options: { type: 'object' },
			},
			save: () => null,
		} );
	} );
	afterAll( () => {
		unregisterBlockType( 'core/block' );
	} );

	const options = { color: 'violet' };

	it( 'are an instance with the chosen options, for a component', () => {
		const [ block ] = getPatternBlocks(
			pattern( 'theme/card', { synced: true } ),
			options
		);
		expect( block ).toMatchObject( {
			name: 'core/block',
			attributes: { ref: 'theme/card', options },
		} );
	} );

	it( 'refer to a user pattern by its ID', () => {
		const [ block ] = getPatternBlocks(
			pattern( 'core/block/7', { type: 'user', id: 7, syncStatus: '' } )
		);
		expect( block.attributes ).toEqual( { ref: 7 } );
	} );

	it( 'are a copy for all other patterns', () => {
		const blocks = [ createBlock( 'core/block', { ref: 1 } ) ];
		expect(
			getPatternBlocks( pattern( 'theme/hero', { blocks } ), options )
		).toBe( blocks );
	} );

	it( 'preview the content of a user pattern until it has options', () => {
		const blocks = [ createBlock( 'core/block', { ref: 1 } ) ];
		const userPattern = pattern( 'core/block/7', {
			type: 'user',
			id: 7,
			syncStatus: '',
			blocks,
		} );
		expect( getPreviewBlocks( userPattern ) ).toBe( blocks );
		expect(
			getPreviewBlocks( userPattern, options )[ 0 ].attributes
		).toEqual( { ref: 7, options } );
	} );
} );

describe( 'hasOwnSpace', () => {
	const block = ( attributes = {}, name = 'core/group' ) => ( {
		name,
		attributes,
		clientId: '',
		isValid: true,
		innerBlocks: [],
	} );

	it( 'is false when the content would touch the edges', () => {
		expect( hasOwnSpace( [ block(), block( { align: 'wide' } ) ] ) ).toBe(
			false
		);
		expect(
			hasOwnSpace( [
				block( { style: { spacing: { padding: { top: '1em' } } } } ),
			] )
		).toBe( false );
	} );

	it.each( [
		[ 'full width', block( { align: 'full' } ) ],
		[ 'a background', block( { backgroundColor: 'accent' } ) ],
		[
			'padding at the sides',
			block( { style: { spacing: { padding: { left: '1em' } } } } ),
		],
		[ 'an instance', block( {}, 'core/block' ) ],
	] )( 'is true with %s', ( _, blockWithSpace ) => {
		expect( hasOwnSpace( [ blockWithSpace ] ) ).toBe( true );
	} );

	it( 'only adds space to previews that have none', () => {
		const padding = expect.objectContaining( {
			css: expect.stringContaining( 'padding' ),
		} );
		const getStyles = ( attributes?: object ) =>
			getPreviewStyles(
				pattern( 'hero', { blocks: [ block( attributes ) ] } )
			);
		expect( getStyles() ).toContainEqual( padding );
		expect( getStyles( { align: 'full' } ) ).not.toContainEqual( padding );
	} );
} );
