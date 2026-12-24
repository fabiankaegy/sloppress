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
} );
