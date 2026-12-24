import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { useRegistry, useSelect } from '@wordpress/data';
import { parse } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { createContext, useContext, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { PATTERN_TYPES } from '../../utils/constants';
import { unlock } from '../../lock-unlock';
import { getPatternName } from './pattern-groups';
import type { PatternItem, PreviewFieldProps } from './types';

const { FavoriteButton, PatternOptions } = unlock( blockEditorPrivateApis );
const { patternPreferences } = unlock( editorPrivateApis );

type Values = Record< string, string > | undefined;

/**
 * The options that are chosen in the list, by the name of the pattern. They
 * only change the previews, nothing is saved.
 */
export const PatternOptionsContext = createContext< {
	options: Record< string, Values >;
	onChangeOptions: ( name: string, values: Values ) => void;
} >( { options: {}, onChangeOptions: () => {} } );

/**
 * Returns an item of the list in the shape that patterns have in the inserter.
 *
 * @param item The item.
 */
export function usePatternOfItem(
	item: PatternItem & Partial< PreviewFieldProps[ 'item' ] >
) {
	return useMemo( () => {
		const isUser = item.type === PATTERN_TYPES.user;
		const content = item.content?.raw ?? '';
		const blocks: Block[] =
			item.blocks ??
			parse( content, { __unstableSkipMigrationLogs: true } );
		return {
			name: getPatternName( item ),
			id: item.id as number,
			type: isUser ? 'user' : item.type,
			title:
				typeof item.title === 'string'
					? item.title
					: ( item.title?.raw ?? item.title?.rendered ),
			description: item.description || item.excerpt?.raw,
			categories: item.categories,
			keywords: item.keywords,
			source: item.source,
			modified: item.modified,
			synced: item.synced,
			syncStatus: item.wp_pattern_sync_status,
			viewportWidth: item.viewportWidth,
			content,
			blocks,
			syncedContent: item.syncedContent,
		};
	}, [ item ] );
}

/**
 * Returns whether a pattern is a favorite of the user, and how to change that.
 *
 * @param name Name of the pattern.
 */
export function useFavorite( name: string ) {
	const registry = useRegistry();
	return {
		isFavorite: useSelect(
			( select ) =>
				!! patternPreferences.getFavorites( select )?.includes( name ),
			[ name ]
		),
		onToggle: () => patternPreferences.toggleFavorite( registry, name ),
	};
}

function OptionsField( { item }: { item: PatternItem } ) {
	const { options, onChangeOptions } = useContext( PatternOptionsContext );
	const pattern = usePatternOfItem( item );
	const favorite = useFavorite( pattern.name );
	return (
		<div className="edit-site-page-patterns__options">
			<PatternOptions
				pattern={ pattern }
				values={ options[ pattern.name ] }
				onChange={ onChangeOptions }
				isCompact
			/>
			<FavoriteButton { ...favorite } />
		</div>
	);
}

export const optionsField = {
	label: __( 'Colors and favorite' ),
	id: 'pattern-options',
	render: OptionsField,
	enableSorting: false,
	filterBy: false as const,
};
