import type { Block } from '@wordpress/blocks';
import { cloneBlock } from '@wordpress/blocks';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import usePatternsState from '../inserter/hooks/use-patterns-state';
import { usePatternPreferences } from './favorites';
import { getPatternBlocks, getPatternGroups } from './groups';
import { searchPatterns } from './search';
import type { InsertPattern } from '../inserter/types';
import type { ParsedBlockPattern } from '../../store/types';
import type { PatternOptionValues, PatternOptionsProps } from './types';

const NO_PATTERNS: ParsedBlockPattern[] = [];

/**
 * The patterns to choose from, the options that were chosen for them, and how
 * they are inserted.
 *
 * @param onInsert     Inserts blocks.
 * @param rootClientId Where patterns are inserted.
 * @param isQuick      Leaves out patterns that would go somewhere else.
 */
export function usePatternLibrary(
	onInsert: InsertPattern,
	rootClientId?: string | null,
	isQuick?: boolean
) {
	const [ allPatterns, categories ] = usePatternsState(
		rootClientId,
		isQuick
	);
	// Shown together, because patterns that come in later would move the others.
	// After that, the list stays while patterns are requested again.
	const isResolving = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).isResolvingPatterns(),
		[]
	);
	const [ isLoading, setIsLoading ] = useState( isResolving );
	if ( isLoading && ! isResolving ) {
		setIsLoading( false );
	}
	const patterns = isLoading ? NO_PATTERNS : allPatterns;
	const groups = useMemo(
		() => getPatternGroups( patterns, categories ),
		[ patterns, categories ]
	);
	const search = useCallback(
		( list: ParsedBlockPattern[], searchValue: string ) =>
			searchPatterns( list, searchValue, ( pattern ) => ( {
				...pattern,
				keywords: pattern.keywords as string[] | undefined,
				categories: categories
					.filter( ( { name } ) =>
						pattern.categories?.includes( name )
					)
					.map( ( { label } ) => label ),
				// The content of a component is only a reference to it.
				content: ( pattern.syncedContent ?? pattern.content ) as string,
			} ) ),
		[ categories ]
	);
	const { favorites, onToggleFavorite, recent, addRecent } =
		usePatternPreferences();
	const [ options, setOptions ] = useState< PatternOptionValues >( {} );
	const onChangeOptions: PatternOptionsProps[ 'onChange' ] = useCallback(
		( name, values ) =>
			setOptions( ( current ) => ( { ...current, [ name ]: values } ) ),
		[]
	);

	const { getClosestAllowedInsertionPointForPattern } = unlock(
		useSelect( blockEditorStore )
	);
	const { createSuccessNotice } = useDispatch( noticesStore );

	const insert = useCallback(
		( selected: ParsedBlockPattern[], category?: string ) => {
			// Patterns that go to the same place are inserted together, so
			// that they keep their order, and a single undo removes them.
			const blocksByRoot = new Map< string, Block[] >();
			const inserted: ParsedBlockPattern[] = [];
			for ( const pattern of selected ) {
				const root = getClosestAllowedInsertionPointForPattern(
					pattern,
					rootClientId
				);
				if ( root === null ) {
					continue;
				}
				const blocks = getPatternBlocks(
					pattern,
					options[ pattern.name ]
				).map( ( block ) => {
					const clonedBlock = cloneBlock( block );
					const metadata = clonedBlock.attributes.metadata as
						{ categories?: string[] } | undefined;
					// Changing the design starts in the category it is from.
					if (
						category &&
						metadata?.categories?.includes( category )
					) {
						metadata.categories = [ category ];
					}
					return clonedBlock;
				} );
				blocksByRoot.set( root, [
					...( blocksByRoot.get( root ) ?? [] ),
					...blocks,
				] );
				inserted.push( pattern );
			}
			if ( ! inserted.length ) {
				return;
			}

			const names = inserted.map( ( { name } ) => name );
			blocksByRoot.forEach( ( blocks, root ) =>
				onInsert( blocks, names.join( ', ' ), false, root )
			);
			addRecent( names );
			createSuccessNotice(
				inserted.length === 1
					? sprintf(
							/* translators: %s: block pattern title. */
							__( 'Pattern "%s" inserted.' ),
							// Registered patterns have a title.
							inserted[ 0 ].title as string
						)
					: sprintf(
							/* translators: %d: number of patterns. */
							_n(
								'%d pattern inserted.',
								'%d patterns inserted.',
								inserted.length
							),
							inserted.length
						),
				{ type: 'snackbar', id: 'inserter-notice' }
			);
		},
		[
			addRecent,
			createSuccessNotice,
			getClosestAllowedInsertionPointForPattern,
			onInsert,
			options,
			rootClientId,
		]
	);

	return {
		isLoading,
		patterns,
		categories,
		groups,
		favorites,
		recent,
		addRecent,
		search,
		insert,
		// What every list of patterns takes.
		gridProps: { options, onChangeOptions, favorites, onToggleFavorite },
	};
}
