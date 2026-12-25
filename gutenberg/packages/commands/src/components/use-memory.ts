import { useCallback, useMemo } from '@wordpress/element';
import { useRegistry, useSelect } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { normalize, type Memory } from '../utils/rank';
import { getRecents, rememberRecent } from '../utils/recents';
import { isContent } from '../utils/arrange';
import type { CommandConfig } from '../store/types';

const SCOPE = 'core/commands';
const MAX_USED = 30;
const MAX_PICKS = 50;
const NO_NAMES: string[] = [];
const NO_PICKS: Record< string, string > = {};

/**
 * Returns what the palette learned from the person, and a function that adds to it.
 *
 * @param recentsKey See `CommandMenuProps`.
 */
export function useMemory( recentsKey?: string ) {
	const registry = useRegistry();
	const { used, picks } = useSelect( ( select ) => {
		const { get } = select( preferencesStore );
		return {
			used:
				( get( SCOPE, 'recentlyUsed' ) as string[] | undefined ) ??
				NO_NAMES,
			picks:
				( get( SCOPE, 'picks' ) as
					Record< string, string > | undefined ) ?? NO_PICKS,
		};
	}, [] );

	const memory = useMemo< Memory >(
		() => ( {
			// The preferences are the same in all browsers, but do not have when it was.
			recent: Array.from(
				new Set( [
					...getRecents( recentsKey ).map( ( { name } ) => name ),
					...used,
				] )
			),
			picks,
		} ),
		[ recentsKey, used, picks ]
	);

	const remember = useCallback(
		( command: CommandConfig, search: string ) => {
			const { name } = command;
			const { get } = registry.select( preferencesStore );
			const { set } = registry.dispatch( preferencesStore );
			const query = normalize( search );
			if ( recentsKey ) {
				const { label, url, path, kind, image } = command;
				rememberRecent(
					recentsKey,
					isContent( command )
						? { name, label, url, path, kind, image }
						: { name }
				);
			}
			registry.batch( () => {
				const names = ( get( SCOPE, 'recentlyUsed' ) ??
					NO_NAMES ) as string[];
				set(
					SCOPE,
					'recentlyUsed',
					[
						name,
						...names.filter( ( item ) => item !== name ),
					].slice( 0, MAX_USED )
				);
				if ( query ) {
					const { [ query ]: _, ...others } = ( get(
						SCOPE,
						'picks'
					) ?? NO_PICKS ) as Record< string, string >;
					set(
						SCOPE,
						'picks',
						Object.fromEntries( [
							[ query, name ],
							...Object.entries( others ).slice(
								0,
								MAX_PICKS - 1
							),
						] )
					);
				}
			} );
		},
		[ registry, recentsKey ]
	);

	return { memory, remember };
}
