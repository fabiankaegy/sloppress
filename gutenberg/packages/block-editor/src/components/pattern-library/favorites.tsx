import { Button as WCButton } from '@wordpress/components';
import { useRegistry, useSelect } from '@wordpress/data';
import type { SelectFunction, DataRegistry } from '@wordpress/data';
import { useCallback, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { store as blockEditorStore } from '../../store';
import { patternFavoritesKey } from '../../store/private-keys';
import { unlock } from '../../lock-unlock';
import { heart, heartFilled } from './icons';

const NO_FAVORITES: string[] = [];

/**
 * Where the favorites of the current user are stored. The editors pass it as
 * the `patternFavoritesKey` setting, since this package has no preferences.
 */
export interface PatternFavorites {
	/** Names of patterns. Some may not exist at the moment. */
	get: ( select: SelectFunction ) => string[] | undefined;
	toggle: ( registry: DataRegistry, name: string ) => void;
}

/**
 * Returns the names of the favorite patterns, and a function that adds or
 * removes one. There is no function where favorites cannot be stored.
 */
export function useFavorites() {
	const registry = useRegistry();
	const storage = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getSettings()[
				patternFavoritesKey
			] as PatternFavorites | undefined,
		[]
	);
	const favorites = useSelect(
		( select ) => storage?.get( select ) ?? NO_FAVORITES,
		[ storage ]
	);
	const toggle = useCallback(
		( name: string ) => storage?.toggle( registry, name ),
		[ storage, registry ]
	);
	return { favorites, onToggleFavorite: storage ? toggle : undefined };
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
