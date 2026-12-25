/**
 * The control of a field that admin-app-fields.php registers.
 */
const { createElement } = window.wp.element;
const { RangeControl } = window.wp.components;

export default {
	'meta.rating': {
		Edit: ( { data, field, onChange } ) =>
			createElement( RangeControl, {
				__next40pxDefaultSize: true,
				label: 'Stars',
				min: 0,
				max: 5,
				value: field.getValue( { item: data } ) ?? 0,
				onChange: ( value ) =>
					onChange( field.setValue( { item: data, value } ) ),
			} ),
	},
};
