import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { useSelect } from '@wordpress/data';
import useDefaultPatternCategories from './use-default-pattern-categories';
import useThemePatterns from './use-theme-patterns';
import usePatterns from '../page-patterns/use-patterns';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	getPatternName,
	isComponent,
	isPage,
	isSitePart,
	PAGES_GROUP,
} from '../page-patterns/pattern-groups';
import type { UserPatternsResult } from '../page-patterns/types';
import {
	PATTERN_TYPES,
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_USER_CATEGORY,
	TEMPLATE_PART_AREA_DEFAULT_CATEGORY,
} from '../../utils/constants';
import { unlock } from '../../lock-unlock';
import type { PatternCategory } from './types';

const { patternPreferences } = unlock( editorPrivateApis );

export default function usePatternCategories() {
	const defaultCategories = useDefaultPatternCategories();
	defaultCategories.push( {
		name: TEMPLATE_PART_AREA_DEFAULT_CATEGORY,
		label: __( 'Uncategorized' ),
	} );
	const themePatterns = useThemePatterns();
	const { patterns: userPatterns, categories: userPatternCategories } =
		usePatterns( PATTERN_TYPES.user ) as UserPatternsResult;

	const favorites = useSelect(
		( select ) => patternPreferences.getFavorites( select ),
		[]
	);

	const patternCategories = useMemo( () => {
		const categoryMap: Record< string, PatternCategory > = {};
		const categoriesWithCounts: PatternCategory[] = [];

		// Create a map for easier counting of patterns in categories.
		defaultCategories.forEach( ( category ) => {
			if ( ! categoryMap[ category.name ] ) {
				categoryMap[ category.name ] = { ...category, count: 0 };
			}
		} );
		userPatternCategories.forEach( ( category ) => {
			if ( ! categoryMap[ category.name ] ) {
				categoryMap[ category.name ] = { ...category, count: 0 };
			}
		} );

		// Update the category counts to reflect theme registered patterns.
		themePatterns.forEach( ( pattern ) => {
			// Whole pages are only listed as such.
			if ( isPage( pattern ) ) {
				return;
			}
			// Some patterns list a category twice.
			new Set< string >( pattern.categories ).forEach( ( category ) => {
				if ( categoryMap[ category ] ) {
					categoryMap[ category ].count += 1;
					categoryMap[ category ].isSitePart =
						categoryMap[ category ].isSitePart !== false &&
						isSitePart( pattern );
				}
			} );
			// If the pattern has no categories, add it to uncategorized.
			if (
				! pattern.categories?.some(
					( category: string ) => categoryMap[ category ]
				) &&
				! isComponent( pattern )
			) {
				categoryMap.uncategorized.count += 1;
			}
		} );

		// Update the category counts to reflect user registered patterns.
		userPatterns.forEach( ( pattern ) => {
			pattern.wp_pattern_category?.forEach( ( catId ) => {
				const category = userPatternCategories.find(
					( cat ) => cat.id === catId
				)?.name;
				if ( categoryMap[ category! ] ) {
					categoryMap[ category! ].count += 1;
					categoryMap[ category! ].isSitePart = false;
				}
			} );
			// If the pattern has no categories, add it to uncategorized.
			if (
				! isComponent( pattern ) &&
				! pattern.wp_pattern_category?.some( ( catId ) =>
					userPatternCategories.find( ( cat ) => cat.id === catId )
				)
			) {
				categoryMap.uncategorized.count += 1;
			}
		} );

		// Filter categories so we only have those containing patterns.
		[ ...defaultCategories, ...userPatternCategories ].forEach(
			( category ) => {
				if (
					category.name !== COMPONENTS_GROUP &&
					categoryMap[ category.name ].count &&
					! categoriesWithCounts.find(
						( cat ) => cat.name === category.name
					)
				) {
					categoriesWithCounts.push( categoryMap[ category.name ] );
				}
			}
		);
		const sortedCategories = categoriesWithCounts.sort( ( a, b ) =>
			a.label.localeCompare( b.label )
		);

		const allPatterns = [
			...themePatterns.map( ( pattern ) => ( {
				...pattern,
				type: PATTERN_TYPES.theme,
			} ) ),
			...userPatterns,
		];
		sortedCategories.unshift(
			{
				name: FAVORITES_GROUP,
				label: __( 'Favorites' ),
				description: __(
					'Your favorite patterns. Only you see this list.'
				),
				count: allPatterns.filter( ( item ) =>
					favorites?.includes( getPatternName( item ) )
				).length,
			},
			{
				name: COMPONENTS_GROUP,
				label: __( 'Components' ),
				description: __(
					'Synced patterns. Changes to the original show everywhere it is used.'
				),
				count: allPatterns.filter( isComponent ).length,
			},
			{
				name: PAGES_GROUP,
				label: __( 'Pages' ),
				description: __( 'Layouts for a whole page.' ),
				count: allPatterns.filter( isPage ).length,
			}
		);

		sortedCategories.unshift( {
			name: PATTERN_USER_CATEGORY,
			label: __( 'Site patterns' ),
			count: userPatterns.length,
		} );

		sortedCategories.unshift( {
			name: PATTERN_DEFAULT_CATEGORY,
			label: __( 'All patterns' ),
			description: __( 'A list of all patterns from all sources.' ),
			count: themePatterns.length + userPatterns.length,
		} );

		return sortedCategories;
	}, [
		defaultCategories,
		themePatterns,
		userPatternCategories,
		userPatterns,
		favorites,
	] );

	return { patternCategories };
}
