import type {
	EditConfigGroup,
	EditConfigRepeater,
	Field,
	Form,
} from '../../types';

/**
 * Returns the control and the fields of a field whose value is an object or a
 * list of objects.
 *
 * @param field The field.
 */
export function getNestedFields(
	field: Pick< Field< any >, 'Edit' >
): EditConfigGroup | EditConfigRepeater | undefined {
	const { Edit } = field;
	return typeof Edit === 'object' &&
		( Edit.control === 'group' || Edit.control === 'repeater' )
		? Edit
		: undefined;
}

/**
 * Returns the form for the fields of such a control.
 *
 * @param config        The configuration of the control.
 * @param config.fields The fields.
 * @param config.form   The form, if there is one.
 */
export function getNestedForm( {
	fields,
	form,
}: {
	fields?: Field< any >[];
	form?: Form;
} ): Form {
	return form ?? { fields: fields?.map( ( { id } ) => id ) };
}

/**
 * Returns the objects in the value of such a field.
 *
 * @param control The control of the field.
 * @param value   The value of the field.
 */
export function getNestedItems(
	control: 'group' | 'repeater',
	value: any
): Record< string, any >[] {
	if ( control === 'group' ) {
		return [ value ?? {} ];
	}
	return Array.isArray( value ) ? value : [];
}
