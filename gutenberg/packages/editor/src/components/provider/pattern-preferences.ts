import type { SelectFunction, DataRegistry } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';

/**
 * The favorite patterns of the current user, by name. Patterns that are gone
 * stay in the list, because their theme or plugin can come back.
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
};
