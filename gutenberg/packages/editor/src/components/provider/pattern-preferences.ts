import type { SelectFunction, DataRegistry } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';

// A few rows of cards.
const MAX_RECENT = 12;

/**
 * The favorite patterns of the current user, and those that were inserted last,
 * by name. Patterns that are gone stay in the lists, because their theme or
 * plugin can come back.
 */
export const patternPreferences = {
	getFavorites: ( select: SelectFunction ): string[] | undefined =>
		select( preferencesStore ).get( 'core', 'favoritePatterns' ),
	toggleFavorite: ( registry: DataRegistry, name: string ) => {
		const favorites =
			patternPreferences.getFavorites( registry.select ) ?? [];
		registry
			.dispatch( preferencesStore )
			.set(
				'core',
				'favoritePatterns',
				favorites.includes( name )
					? favorites.filter( ( other ) => other !== name )
					: [ ...favorites, name ]
			);
	},
	/**
	 * Returns the last one first.
	 *
	 * @param select The select function of the registry.
	 */
	getRecent: ( select: SelectFunction ): string[] | undefined =>
		select( preferencesStore ).get( 'core', 'recentPatterns' ),
	addRecent: ( registry: DataRegistry, names: string[] ) => {
		const recent = patternPreferences.getRecent( registry.select ) ?? [];
		registry
			.dispatch( preferencesStore )
			.set(
				'core',
				'recentPatterns',
				Array.from( new Set( [ ...names, ...recent ] ) ).slice(
					0,
					MAX_RECENT
				)
			);
	},
};
