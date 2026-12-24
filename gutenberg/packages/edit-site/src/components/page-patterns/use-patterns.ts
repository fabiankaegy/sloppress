import { parse } from '@wordpress/blocks';
import { useSelect, createSelector } from '@wordpress/data';
import type { SelectFunction } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import type { TemplatePartArea, WpTemplatePart } from '@wordpress/core-data';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { useMemo } from '@wordpress/element';
import { filterOutDuplicatesByName } from './utils';
import {
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_TYPES,
	PATTERN_SYNC_TYPES,
	TEMPLATE_PART_POST_TYPE,
	TEMPLATE_PART_AREA_DEFAULT_CATEGORY,
} from '../../utils/constants';
import { unlock } from '../../lock-unlock';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	getPatternName,
	isComponent,
	isPage,
	PAGES_GROUP,
	sortPatterns,
} from './pattern-groups';
import { searchItems } from './search-items';
import { store as editSiteStore } from '../../store';
import type {
	PatternItem,
	PatternPermissions,
	UsePatternsOptions,
} from './types';

const { patternPreferences } = unlock( editorPrivateApis );

const EMPTY_PATTERN_LIST: PatternItem[] = [];

const selectTemplateParts = createSelector(
	( select: SelectFunction, categoryId?: string, search = '' ) => {
		const {
			getEntityRecords,
			getCurrentTheme,
			isResolving: isResolvingSelector,
		} = select( coreStore );

		const query = { per_page: -1 };
		const templateParts =
			getEntityRecords< WpTemplatePart >(
				'postType',
				TEMPLATE_PART_POST_TYPE,
				query
			) ?? EMPTY_PATTERN_LIST;

		// In the case where a custom template part area has been removed we need
		// the current list of areas to cross check against so orphaned template
		// parts can be treated as uncategorized.
		const knownAreas = getCurrentTheme()?.default_template_part_areas || [];

		const templatePartAreas = knownAreas.map(
			( area: TemplatePartArea ) => area.area
		);

		const templatePartHasCategory = (
			item: PatternItem,
			category?: string
		) => {
			if ( category !== TEMPLATE_PART_AREA_DEFAULT_CATEGORY ) {
				return item.area === category;
			}

			return (
				item.area === category ||
				! templatePartAreas.includes( item.area )
			);
		};

		const isResolving = isResolvingSelector( 'getEntityRecords', [
			'postType',
			TEMPLATE_PART_POST_TYPE,
			query,
		] );

		const patterns = searchItems( templateParts, search, {
			categoryId,
			hasCategory: templatePartHasCategory,
		} );

		return { patterns, isResolving };
	},
	( select ) => [
		select( coreStore ).getEntityRecords(
			'postType',
			TEMPLATE_PART_POST_TYPE,
			{
				per_page: -1,
			}
		),
		select( coreStore ).isResolving( 'getEntityRecords', [
			'postType',
			TEMPLATE_PART_POST_TYPE,
			{ per_page: -1 },
		] ),
		select( coreStore ).getCurrentTheme()?.default_template_part_areas,
	]
);

const selectThemePatterns = createSelector(
	( select: SelectFunction ) => {
		const { getSettings } = unlock( select( editSiteStore ) );
		const { isResolving: isResolvingSelector, hasFinishedResolution } =
			select( coreStore );
		const settings = getSettings();
		const blockPatterns =
			settings.__experimentalAdditionalBlockPatterns ??
			settings.__experimentalBlockPatterns;

		const restBlockPatterns = select( coreStore ).getBlockPatterns();

		const patterns = [
			...( blockPatterns || [] ),
			...( restBlockPatterns || [] ),
		]
			.filter( filterOutDuplicatesByName )
			.filter( ( pattern ) => pattern.inserter !== false )
			.map( ( pattern ) => ( {
				...pattern,
				keywords: pattern.keywords || [],
				type: PATTERN_TYPES.theme,
				blocks: parse( pattern.content, {
					__unstableSkipMigrationLogs: true,
				} ),
			} ) );
		return {
			patterns,
			isResolving: isResolvingSelector( 'getBlockPatterns' ),
			isMissing:
				! restBlockPatterns?.length &&
				! hasFinishedResolution( 'getBlockPatterns' ),
		};
	},
	( select ) => [
		select( coreStore ).getBlockPatterns(),
		select( coreStore ).isResolving( 'getBlockPatterns' ),
		unlock( select( editSiteStore ) ).getSettings(),
	]
);

const selectPatterns = createSelector(
	(
		select: SelectFunction,
		categoryId?: string,
		syncStatus?: string,
		search = ''
	) => {
		const {
			patterns: themePatterns,
			isResolving: isResolvingThemePatterns,
			isMissing: isMissingThemePatterns,
		} = selectThemePatterns( select );
		const {
			patterns: userPatterns,
			isResolving: isResolvingUserPatterns,
			isMissing: isMissingUserPatterns,
			categories: userPatternCategories,
		} = selectUserPatterns( select );

		// Shown together, because the ones that come later would move the others.
		if ( isMissingThemePatterns || isMissingUserPatterns ) {
			return { patterns: EMPTY_PATTERN_LIST, isResolving: true };
		}

		// In the order of the inserter.
		let patterns = [
			...( userPatterns || [] ),
			...( themePatterns || [] ),
		];

		if ( syncStatus ) {
			// User patterns can have their sync statuses checked directly
			// Other patterns are only synced when they are registered that way.
			patterns = patterns.filter( ( pattern ) => {
				return pattern.type === PATTERN_TYPES.user
					? ( pattern.wp_pattern_sync_status ||
							PATTERN_SYNC_TYPES.full ) === syncStatus
					: ( pattern.synced
							? PATTERN_SYNC_TYPES.full
							: PATTERN_SYNC_TYPES.unsynced ) === syncStatus;
			} );
		}

		const registeredCategories =
			select( coreStore ).getBlockPatternCategories();
		const getCategories = ( item: PatternItem ) =>
			item.type === PATTERN_TYPES.user
				? userPatternCategories
						?.filter( ( { id } ) =>
							item.wp_pattern_category?.includes( id )
						)
						.map( ( { label } ) => label )
				: registeredCategories
						?.filter( ( { name } ) =>
							item.categories?.includes( name )
						)
						.map( ( { label } ) => label );

		if ( categoryId === PATTERN_DEFAULT_CATEGORY ) {
			patterns = sortPatterns( patterns, registeredCategories );
		}

		const favorites = patternPreferences.getFavorites( select );
		if ( categoryId ) {
			patterns = searchItems( patterns, search, {
				categoryId,
				getCategories,
				hasCategory: ( item, currentCategory ) => {
					if ( currentCategory === FAVORITES_GROUP ) {
						return favorites?.includes( getPatternName( item ) );
					}
					if ( currentCategory === COMPONENTS_GROUP ) {
						return isComponent( item );
					}
					if ( isPage( item ) || currentCategory === PAGES_GROUP ) {
						return (
							isPage( item ) && currentCategory === PAGES_GROUP
						);
					}
					if ( item.type === PATTERN_TYPES.user ) {
						return item.wp_pattern_category?.some(
							( catId ) =>
								userPatternCategories.find(
									( cat ) => cat.id === catId
								)?.slug === currentCategory
						);
					}
					return item.categories?.includes( currentCategory! );
				},
			} );
		} else {
			patterns = searchItems( patterns, search, {
				getCategories,
				hasCategory: ( item ) => {
					if ( isComponent( item ) || isPage( item ) ) {
						return false;
					}
					if ( item.type === PATTERN_TYPES.user ) {
						return (
							userPatternCategories?.length &&
							( ! item.wp_pattern_category?.length ||
								! item.wp_pattern_category?.some( ( catId ) =>
									userPatternCategories.find(
										( cat ) => cat.id === catId
									)
								) )
						);
					}

					// Also when its categories are not registered.
					return ! item.categories?.some( ( category ) =>
						registeredCategories?.some(
							( { name } ) => name === category
						)
					);
				},
			} );
		}
		return {
			patterns,
			isResolving: isResolvingThemePatterns || isResolvingUserPatterns,
		};
	},
	( select ) => [
		selectThemePatterns( select ),
		selectUserPatterns( select ),
		select( coreStore ).getBlockPatternCategories(),
		patternPreferences.getFavorites( select ),
	]
);

const selectUserPatterns = createSelector(
	( select: SelectFunction, syncStatus?: string, search = '' ) => {
		const {
			getEntityRecords,
			isResolving: isResolvingSelector,
			hasFinishedResolution,
			getUserPatternCategories,
		} = select( coreStore );

		const query = { per_page: -1 };
		const patternPosts = getEntityRecords(
			'postType',
			PATTERN_TYPES.user,
			query
		);
		const userPatternCategories = getUserPatternCategories();
		let patterns = patternPosts ?? EMPTY_PATTERN_LIST;
		const isResolving = isResolvingSelector( 'getEntityRecords', [
			'postType',
			PATTERN_TYPES.user,
			query,
		] );

		if ( syncStatus ) {
			patterns = patterns.filter(
				( pattern ) =>
					pattern.wp_pattern_sync_status ||
					PATTERN_SYNC_TYPES.full === syncStatus
			);
		}

		patterns = searchItems( patterns, search, {
			// We exit user pattern retrieval early if we aren't in the
			// catch-all category for user created patterns, so it has
			// to be in the category.
			hasCategory: () => true,
		} );

		return {
			patterns,
			isResolving,
			isMissing:
				! patternPosts &&
				! hasFinishedResolution( 'getEntityRecords', [
					'postType',
					PATTERN_TYPES.user,
					query,
				] ),
			categories: userPatternCategories,
		};
	},
	( select ) => [
		select( coreStore ).getEntityRecords( 'postType', PATTERN_TYPES.user, {
			per_page: -1,
		} ),
		select( coreStore ).isResolving( 'getEntityRecords', [
			'postType',
			PATTERN_TYPES.user,
			{ per_page: -1 },
		] ),
		select( coreStore ).getUserPatternCategories(),
	]
);

export function useAugmentPatternsWithPermissions( patterns?: PatternItem[] ) {
	const idsAndTypes = useMemo(
		() =>
			patterns
				?.filter( ( record ) => record.type !== PATTERN_TYPES.theme )
				.map( ( record ) => [ record.type, record.id ] ) ?? [],
		[ patterns ]
	);

	const permissions = useSelect(
		( select ) => {
			const { getEntityRecordPermissions } = unlock(
				select( coreStore )
			);
			return idsAndTypes.reduce( ( acc, [ type, id ] ) => {
				acc[ id! ] = getEntityRecordPermissions( 'postType', type, id );
				return acc;
			}, {} as PatternPermissions );
		},
		[ idsAndTypes ]
	);

	return useMemo(
		() =>
			patterns?.map( ( record ) => ( {
				...record,
				permissions: permissions?.[ record.id! ] ?? {},
			} ) ) ?? [],
		[ patterns, permissions ]
	);
}

const usePatterns = (
	postType: string,
	categoryId?: string,
	{ search = '', syncStatus }: UsePatternsOptions = {}
) => {
	return useSelect(
		( select ) => {
			if ( postType === TEMPLATE_PART_POST_TYPE ) {
				return selectTemplateParts( select, categoryId, search );
			} else if ( postType === PATTERN_TYPES.user && !! categoryId ) {
				const appliedCategory =
					categoryId === 'uncategorized' ? '' : categoryId;
				return selectPatterns(
					select,
					appliedCategory,
					syncStatus,
					search
				);
			} else if ( postType === PATTERN_TYPES.user ) {
				return selectUserPatterns( select, syncStatus, search );
			}
			return {
				patterns: EMPTY_PATTERN_LIST,
				isResolving: false,
			};
		},
		[ categoryId, postType, search, syncStatus ]
	);
};

export default usePatterns;
