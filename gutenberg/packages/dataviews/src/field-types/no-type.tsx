import type { SortDirection } from '../types';
import type { FieldType } from '../types/private';
import { OPERATOR_IS, OPERATOR_IS_NOT } from '../constants';
import { getAllOperatorNames } from '../utils/operators';
import render from './utils/render-default';
import sortText from './utils/sort-text';
import sortNumber from './utils/sort-number';
import isValidMaxLength from './utils/is-valid-max-length';
import isValidMinLength from './utils/is-valid-min-length';
import isValidRequired from './utils/is-valid-required';
import isValidRequiredForArray from './utils/is-valid-required-for-array';
import isValidElements from './utils/is-valid-elements';
import getValueFormatted from './utils/get-value-formatted-default';

const sort = ( a: any, b: any, direction: SortDirection ) => {
	if ( typeof a === 'number' && typeof b === 'number' ) {
		return sortNumber( a, b, direction );
	}

	return sortText( a, b, direction );
};

export default {
	// type: no type for this one
	render,
	Edit: null,
	sort,
	enableSorting: true,
	enableGlobalSearch: false,
	defaultOperators: [ OPERATOR_IS, OPERATOR_IS_NOT ],
	validOperators: getAllOperatorNames(),
	format: {},
	getValueFormatted,
	validate: {
		// The value can be a list, for example of media or groups of fields.
		required: ( item, field ) =>
			Array.isArray( field.getValue( { item } ) )
				? isValidRequiredForArray( item, field )
				: isValidRequired( item, field ),
		elements: isValidElements,
		minLength: isValidMinLength,
		maxLength: isValidMaxLength,
	},
} satisfies FieldType< any >;
