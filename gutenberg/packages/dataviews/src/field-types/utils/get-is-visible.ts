import type {
	Field,
	FilterOperator,
	NormalizedField,
	VisibilityRule,
} from '../../types';
import { getOperatorByName } from '../../utils/operators';
import getValueFromId from './get-value-from-id';

function isRuleMet< Item >(
	rule: VisibilityRule,
	fields: Field< Item >[],
	item: Item
): boolean {
	const filter = getOperatorByName( rule.operator ?? 'is' )?.filter as
		FilterOperator< Item > | undefined;
	const getValue =
		fields.find( ( { id } ) => id === rule.field )?.getValue ??
		getValueFromId( rule.field );
	// An operator compares what `getValue` returns, and needs nothing else.
	const field = { id: rule.field, getValue } as NormalizedField< Item >;

	return filter ? filter( item, field, rule.value ) : true;
}

/**
 * Returns the callback that decides if a field is displayed, from the one of the
 * field and its conditions.
 *
 * @param field             The field.
 * @param field.isVisible   Its callback.
 * @param field.visibleWhen Its conditions.
 * @param fields            All fields of the item.
 * @return The callback, if the visibility depends on anything.
 */
export default function getIsVisible< Item >(
	{ isVisible, visibleWhen }: Field< Item >,
	fields: Field< Item >[]
): NormalizedField< Item >[ 'isVisible' ] {
	if ( ! visibleWhen ) {
		return isVisible;
	}

	const rules = Array.isArray( visibleWhen ) ? visibleWhen : [ visibleWhen ];
	return ( item ) =>
		isVisible?.( item ) !== false &&
		rules.every( ( rule ) => isRuleMet( rule, fields, item ) );
}
