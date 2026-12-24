import { forwardRef } from 'react';
import { useCheckboxRootContext } from '../root/CheckboxRootContext.mjs';
import { CheckboxIndicator as Original } from './CheckboxIndicator.mjs';

export const CheckboxIndicator = forwardRef( function CheckboxIndicator( props, ref ) {
	const { checked, indeterminate } = useCheckboxRootContext();
	return checked || indeterminate || props.keepMounted ? <Original { ...props } ref={ ref } /> : null;
} );
