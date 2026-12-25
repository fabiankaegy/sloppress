import { useMemo } from '@wordpress/element';
import DataForm from '../../dataform';
import { getNestedForm } from '../../field-types/utils/nested-fields';
import type { DataFormControlProps } from '../../types';
import { ValidatedFieldset } from '../validated-form-controls';
import getCustomValidity from './utils/get-custom-validity';

/**
 * Edits an object, with a field for each of its properties.
 *
 * @param props
 * @param props.data
 * @param props.field
 * @param props.onChange
 * @param props.hideLabelFromVision
 * @param props.validity
 * @param props.config
 */
export default function Group< Item >( {
	data,
	field,
	onChange,
	hideLabelFromVision,
	validity,
	config,
}: DataFormControlProps< Item > ) {
	const fields = config!.fields!;
	const form = useMemo( () => getNestedForm( config! ), [ config ] );
	const value = field.getValue( { item: data } ) ?? {};

	return (
		<ValidatedFieldset
			label={ field.label }
			hideLabelFromVision={ hideLabelFromVision }
			description={ field.description }
			disabled={ field.isDisabled( { item: data, field } ) }
			customValidity={ getCustomValidity( field.isValid, validity ) }
			hasValue
		>
			<div className="dataviews-controls__group">
				<DataForm
					data={ value }
					fields={ fields }
					form={ form }
					validity={ validity?.children }
					onChange={ ( edits ) =>
						onChange(
							field.setValue( {
								item: data,
								value: { ...value, ...edits },
							} )
						)
					}
				/>
			</div>
		</ValidatedFieldset>
	);
}
