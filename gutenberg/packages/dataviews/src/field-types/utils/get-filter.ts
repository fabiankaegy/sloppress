import type { FilterOperatorMap } from '../../types';
import type { FieldType } from '../../types/private';
import { getOperatorByName } from '../../utils/operators';

/** The filters of each type. Most fields of a list have the same type. */
const filtersByType = new WeakMap< object, FilterOperatorMap< any > >();

export default function getFilter< Item >(
	fieldType: FieldType< Item >
): FilterOperatorMap< Item > {
	const known = filtersByType.get( fieldType );
	if ( known ) {
		return known;
	}
	const filters = fieldType.validOperators.reduce(
		( accumulator, operator ) => {
			const operatorObj = getOperatorByName( operator );
			if ( operatorObj?.filter ) {
				accumulator[ operator ] = operatorObj.filter;
			}
			return accumulator;
		},
		{} as FilterOperatorMap< Item >
	);
	filtersByType.set( fieldType, filters );
	return filters;
}
