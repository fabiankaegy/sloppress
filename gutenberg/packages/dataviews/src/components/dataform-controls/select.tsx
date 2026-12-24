import { Spinner as WCSpinner } from '@wordpress/components';
import { useCallback } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { DataFormControlProps } from '../../types';
import useElements from '../../hooks/use-elements';
import { ValidatedSelectControl } from '../validated-form-controls';
import getCustomValidity from './utils/get-custom-validity';

export default function Select< Item >( {
	data,
	field,
	onChange,
	hideLabelFromVision,
	markWhenOptional,
	validity,
}: DataFormControlProps< Item > ) {
	const { type, label, description, getValue, setValue, isValid } = field;
	const disabled = field.isDisabled( { item: data, field } );

	const isMultiple = type === 'array';
	const value = getValue( { item: data } ) ?? ( isMultiple ? [] : '' );

	const onChangeControl = useCallback(
		( newValue: any ) =>
			onChange( setValue( { item: data, value: newValue } ) ),
		[ data, onChange, setValue ]
	);

	const { elements, isLoading } = useElements( {
		elements: field.elements,
		getElements: field.getElements,
	} );

	if ( isLoading ) {
		return <WCSpinner />;
	}

	// The browser would show the first option for a value that is not an option.
	const isOption =
		isMultiple ||
		elements.some(
			( element ) => String( element.value ) === String( value )
		);
	const options = isOption
		? elements
		: [ { value, label: String( value ) || __( 'Select' ) }, ...elements ];

	return (
		<ValidatedSelectControl
			required={ !! field.isValid?.required }
			markWhenOptional={ markWhenOptional }
			customValidity={ getCustomValidity( isValid, validity ) }
			label={ label }
			value={ value }
			help={ description }
			options={ options }
			onChange={ onChangeControl }
			hideLabelFromVision={ hideLabelFromVision }
			multiple={ isMultiple }
			disabled={ disabled }
		/>
	);
}
