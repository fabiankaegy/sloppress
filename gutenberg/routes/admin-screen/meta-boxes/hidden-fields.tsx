/** A hidden field of a classic form, such as its nonce. */
export interface HiddenField {
	name: string;
	value: string;
	id: string;
}

/**
 * The hidden fields of a classic form, for a form that React draws.
 *
 * @param props
 * @param props.fields The fields.
 */
export const HiddenFields = ( { fields }: { fields: HiddenField[] } ) =>
	fields.map( ( { name, value, id }, index ) => (
		<input
			key={ `${ name } ${ index }` }
			type="hidden"
			name={ name }
			id={ id || undefined }
			value={ value }
		/>
	) );

/**
 * Sends the value of a control that has no field of its own, such as a switch.
 *
 * @param props
 * @param props.name  The name of the field.
 * @param props.value The value. The form leaves the field out while it is empty, like a checkbox that is off.
 * @param props.saved What the server has, so that `watchChanges()` knows whether it is different.
 */
export const ValueField = ( {
	name,
	value,
	saved,
}: {
	name: string;
	value: string;
	saved: string;
} ) => (
	<input
		type="hidden"
		name={ name }
		value={ value }
		disabled={ value === '' }
		data-admin-app-value={ saved }
	/>
);
