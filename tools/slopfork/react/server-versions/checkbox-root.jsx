import { forwardRef } from 'react';
import { visuallyHidden, visuallyHiddenInput } from '@base-ui/utils/visuallyHidden';
import { useCheckboxGroupContext } from '../../checkbox-group/CheckboxGroupContext.mjs';
import { useFieldItemContext } from '../../field/item/FieldItemContext.mjs';
import { DEFAULT_FIELD_ROOT_CONTEXT, useFieldRootContext } from '../../internals/field-root-context/FieldRootContext.mjs';
import { useLabelableContext } from '../../internals/labelable-provider/LabelableContext.mjs';
import { NOOP } from '../../internals/noop.mjs';
import { useButton } from '../../internals/use-button/useButton.mjs';
import { useBaseUiId } from '../../internals/useBaseUiId.mjs';
import { useRenderElement } from '../../internals/useRenderElement.mjs';
import { getCheckboxStateAttributesMapping } from '../utils/getCheckboxStateAttributesMapping.mjs';
import { CheckboxRoot as Original } from './CheckboxRoot.mjs';
import { CheckboxRootContext } from './CheckboxRootContext.mjs';

export { PARENT_CHECKBOX } from './CheckboxRoot.mjs';

export const CheckboxRoot = forwardRef( function CheckboxRoot( props, ref ) {
	const isInside =
		useCheckboxGroupContext() ||
		useFieldRootContext() !== DEFAULT_FIELD_ROOT_CONTEXT ||
		useLabelableContext().registerControlId !== NOOP ||
		useFieldItemContext().disabled;
	return isInside || props.parent ? <Original { ...props } ref={ ref } /> : <SingleCheckbox { ...props } />;
} );

/** A checkbox that is not part of a field or a group. */
function SingleCheckbox( props ) {
	const {
		checked = props.defaultChecked ?? false,
		className,
		defaultChecked,
		disabled = false,
		form,
		id: idProp,
		indeterminate = false,
		inputRef,
		name,
		onCheckedChange,
		parent,
		readOnly = false,
		render,
		required = false,
		uncheckedValue,
		value,
		nativeButton = false,
		style,
		...elementProps
	} = props;
	const id = useBaseUiId();
	const defaultInputId = useBaseUiId();
	useBaseUiId();
	const inputId = idProp || defaultInputId;
	const { getButtonProps } = useButton( { disabled, native: nativeButton } );
	const state = { ...DEFAULT_FIELD_ROOT_CONTEXT.state, checked, disabled, readOnly, required, indeterminate };
	const element = useRenderElement( 'span', props, {
		state,
		props: [
			{
				id: nativeButton ? inputId : id,
				role: 'checkbox',
				'aria-checked': indeterminate ? 'mixed' : checked,
				'aria-readonly': readOnly || undefined,
				'aria-required': required || undefined,
			},
			elementProps,
			getButtonProps,
		],
		stateAttributesMapping: getCheckboxStateAttributesMapping( state ),
	} );
	const inputProps = {
		checked,
		disabled,
		form,
		name,
		id: nativeButton ? undefined : inputId,
		required,
		style: name ? visuallyHiddenInput : visuallyHidden,
		tabIndex: -1,
		type: 'checkbox',
		'aria-hidden': true,
	};
	if ( value !== undefined ) {
		inputProps.value = value || '';
	}
	return (
		<CheckboxRootContext.Provider value={ state }>
			{ element }
			{ ! checked && name && uncheckedValue !== undefined && <input type="hidden" form={ form } name={ name } value={ uncheckedValue } disabled={ disabled } /> }
			<input { ...inputProps } />
		</CheckboxRootContext.Provider>
	);
}
