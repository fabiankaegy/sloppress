import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { registerBlockType, unregisterBlockType } from '@wordpress/blocks';
import { getParsedPattern } from '../utils';

describe( 'getParsedPattern', () => {
	beforeAll( () => {
		registerBlockType( 'core/test-pattern-instance', {
			apiVersion: 3,
			title: 'Instance',
			category: 'text',
			attributes: {
				ref: { type: [ 'number', 'string' ] },
				metadata: { type: 'object' },
			},
			save: () => null,
		} as any );
	} );

	afterAll( () => {
		unregisterBlockType( 'core/test-pattern-instance' );
	} );

	const pattern = {
		name: 'theme/hero',
		title: 'Hero',
		content: '<!-- wp:test-pattern-instance {"ref":"theme/hero"} /-->',
	} as any;

	it( 'records the pattern on the block when the pattern is one block', () => {
		expect(
			getParsedPattern( { ...pattern } ).blocks[ 0 ].attributes
		).toEqual( {
			ref: 'theme/hero',
			metadata: { name: 'Hero', patternName: 'theme/hero' },
		} );
	} );

	it( 'leaves an instance of a synced pattern as it is', () => {
		expect(
			getParsedPattern( { ...pattern, synced: true } ).blocks[ 0 ]
				.attributes
		).toEqual( { ref: 'theme/hero' } );
	} );
} );
