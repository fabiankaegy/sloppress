import type { SelectFunction, DataRegistry } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';

/**
 * The favorite patterns of the current user, by name. Patterns that are gone
 * stay in the list, because their theme or plugin can come back.
 */
export const patternFavorites = {
	get: ( select: SelectFunction ): string[] | undefined =>
		select( preferencesStore ).get( 'core', 'favoritePatterns' ),
	toggle: ( registry: DataRegistry, name: string ) => {
		const favorites = patternFavorites.get( registry.select ) ?? [];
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
