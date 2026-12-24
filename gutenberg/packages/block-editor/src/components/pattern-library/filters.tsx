import { useMemo, useState } from '@wordpress/element';
import { _n, sprintf } from '@wordpress/i18n';
import { VisuallyHidden } from '@wordpress/ui';
import { PatternsFilter } from '../inserter/block-patterns-tab/patterns-filter';
import { allPatternsCategory } from '../inserter/block-patterns-tab/utils';
import { getShownFilters, NO_FILTERS } from './filter-rules';
import type { PatternFilters } from './filter-rules';
import type { PatternsFilterProps } from '../inserter/types';

/**
 * The filters, and a function to change them. The inserter shares them with the
 * modal that it opens.
 */
export function usePatternFilters() {
	const [ filters, setFilters ] = useState( NO_FILTERS );
	return useMemo( () => [ filters, setFilters ] as const, [ filters ] );
}

export type PatternFiltersState = ReturnType< typeof usePatternFilters >;

/**
 * The menu with the filters, and how many of them are on.
 *
 * @param props
 * @param props.category           What is listed.
 * @param props.filters            The filters.
 * @param props.onChange           Sets the filters.
 * @param props.scrollContainerRef The list, which starts from the top again.
 */
export function PatternFiltersMenu( {
	category = allPatternsCategory,
	filters,
	onChange,
	scrollContainerRef,
}: Pick< PatternsFilterProps, 'scrollContainerRef' > & {
	category?: PatternsFilterProps[ 'category' ];
	filters: PatternFilters;
	onChange: PatternFiltersState[ 1 ];
} ) {
	const shown = getShownFilters( filters, category.name );
	const count = Object.values( shown ).filter(
		( value ) => value !== 'all'
	).length;
	const set = ( name: keyof PatternFilters ) => ( value: string ) =>
		onChange( ( current ) => ( { ...current, [ name ]: value } ) );
	return (
		<div className="block-editor-pattern-library__filters">
			<PatternsFilter
				category={ category }
				scrollContainerRef={ scrollContainerRef }
				patternSourceFilter={ shown.source }
				patternSyncFilter={ shown.syncStatus }
				patternAuthorFilter={ shown.author }
				setPatternSourceFilter={ set( 'source' ) }
				setPatternSyncFilter={ set( 'syncStatus' ) }
				setPatternAuthorFilter={ set( 'author' ) }
			/>
			{ count > 0 && (
				<span className="block-editor-pattern-library__filters-count">
					<span aria-hidden="true">{ count }</span>
					<VisuallyHidden>
						{ sprintf(
							/* translators: %d: number of filters. */
							_n( '%d filter is on', '%d filters are on', count ),
							count
						) }
					</VisuallyHidden>
				</span>
			) }
		</div>
	);
}
