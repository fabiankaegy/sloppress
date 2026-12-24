import { Button as WCButton } from '@wordpress/components';
import { useRegistry, useSelect } from '@wordpress/data';
import type { SelectFunction, DataRegistry } from '@wordpress/data';
import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { heart, heartFilled } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import { store as blockEditorStore } from '../../store';
import { patternPreferencesKey } from '../../store/private-keys';
import { unlock } from '../../lock-unlock';

const NO_PATTERNS: string[] = [];

/**
 * Where the choices of the current user are stored. The editors pass it as the
 * `patternPreferencesKey` setting, since this package has no preferences.
 */
interface PatternPreferences {
	/** Names of patterns. Some may not exist at the moment. */
	getFavorites: ( select: SelectFunction ) => string[] | undefined;
	toggleFavorite: ( registry: DataRegistry, name: string ) => void;
	/** Names of the patterns that were used last. */
	getRecent: ( select: SelectFunction ) => string[] | undefined;
	addRecent: ( registry: DataRegistry, names: string[] ) => void;
}

/**
 * Returns the names of the favorite patterns, and of those that were used last.
 *
 * Without a place to store favorites, there is no function to change them.
 */
export function usePatternPreferences() {
	const registry = useRegistry();
	const storage = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getSettings()[
				patternPreferencesKey
			] as PatternPreferences | undefined,
		[]
	);
	const favorites = useSelect(
		( select ) => storage?.getFavorites( select ) ?? NO_PATTERNS,
		[ storage ]
	);
	// Stays the same while the list is open. Cards would move under the mouse.
	const [ recent ] = useState(
		() => storage?.getRecent( registry.select ) ?? NO_PATTERNS
	);
	const onToggleFavorite = useCallback(
		( name: string ) => storage?.toggleFavorite( registry, name ),
		[ storage, registry ]
	);
	const addRecent = useCallback(
		( names: string[] ) => storage?.addRecent( registry, names ),
		[ storage, registry ]
	);
	return {
		favorites,
		onToggleFavorite: storage ? onToggleFavorite : undefined,
		recent,
		addRecent,
	};
}

/**
 * Adds a pattern to the favorites, or removes it.
 *
 * @param props
 * @param props.isFavorite Whether it is one.
 * @param props.onToggle   Called to change that.
 * @param props.tabIndex   Whether the button is a tab stop.
 */
export function FavoriteButton( {
	isFavorite,
	onToggle,
	tabIndex,
}: {
	isFavorite: boolean;
	onToggle: () => void;
	tabIndex?: number;
} ) {
	return (
		<WCButton
			className="block-editor-pattern-favorite"
			data-favorite={ isFavorite || undefined }
			icon={ isFavorite ? heartFilled : heart }
			iconSize={ 20 }
			label={
				isFavorite
					? __( 'Remove from favorites' )
					: __( 'Add to favorites' )
			}
			size="small"
			tabIndex={ tabIndex }
			onClick={ onToggle }
		/>
	);
}

/**
 * Stands in for the list of favorites while there are none.
 */
export function NoFavorites() {
	const ref = useRef< HTMLParagraphElement >( null );
	useEffect( () => {
		// The button that removed the last favorite is gone, with the focus.
		const { activeElement, body } = ref.current!.ownerDocument;
		if ( activeElement === body ) {
			ref.current!.focus();
		}
	}, [] );
	return (
		<Text
			render={ <p ref={ ref } tabIndex={ -1 } /> }
			className="block-editor-pattern-library__empty"
		>
			{ __(
				'No favorites yet. Select the heart on a pattern to find it here.'
			) }
		</Text>
	);
}
