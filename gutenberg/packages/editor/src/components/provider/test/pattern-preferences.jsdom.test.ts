import { describe, expect, it } from 'vitest';
import { createRegistry } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { patternPreferences } from '../pattern-preferences';

function setup() {
	const registry = createRegistry();
	registry.register( preferencesStore );
	return registry;
}

describe( 'patternPreferences', () => {
	it( 'adds and removes favorites', () => {
		const registry = setup();
		patternPreferences.toggleFavorite( registry, 'a' );
		patternPreferences.toggleFavorite( registry, 'b' );
		patternPreferences.toggleFavorite( registry, 'a' );
		expect( patternPreferences.getFavorites( registry.select ) ).toEqual( [
			'b',
		] );
	} );

	it( 'keeps the last patterns that were used, each one once', () => {
		const registry = setup();
		const names = Array.from( { length: 12 }, ( _, i ) => `p${ i }` );
		patternPreferences.addRecent( registry, names );
		patternPreferences.addRecent( registry, [ 'p3', 'new' ] );
		const recent = patternPreferences.getRecent( registry.select );
		expect( recent?.slice( 0, 4 ) ).toEqual( [ 'p3', 'new', 'p0', 'p1' ] );
		expect( recent ).toHaveLength( 12 );
	} );
} );
