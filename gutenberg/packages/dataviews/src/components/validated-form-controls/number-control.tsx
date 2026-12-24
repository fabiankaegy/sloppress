import { forwardRef, useRef } from '@wordpress/element';
import { useMergeRefs } from '@wordpress/compose';
import { __experimentalNumberControl as NumberControl } from '@wordpress/components';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	ControlWithError,
} from '@wordpress/ui';
import type { ValidatedControlProps } from './types';

type NumberControlProps = React.ComponentProps< typeof NumberControl >;

type StateReducer = NonNullable<
	NumberControlProps[ '__unstableStateReducer' ]
>;

type ValidatedNumberControlProps = NumberControlProps & ValidatedControlProps;

/**
 * Keeps a required field empty when it loses the focus. Otherwise, it gets a 0
 * that nobody typed, and never shows that it needs a value.
 *
 * @param state  The next state of the control.
 * @param action What happened.
 */
const keepEmptyValue: StateReducer = ( state, action ) => {
	const input = action.payload?.event?.target as HTMLInputElement | undefined;
	return ( action.type === 'COMMIT' || action.type === 'PRESS_ENTER' ) &&
		input?.value === ''
		? { ...state, value: '' }
		: state;
};

const UnforwardedValidatedNumberControl = (
	{
		required,
		customValidity,
		markWhenOptional,
		...restProps
	}: ValidatedNumberControlProps,
	forwardedRef: React.ForwardedRef< HTMLInputElement >
) => {
	const validityTargetRef = useRef< HTMLInputElement >( null );
	const mergedRefs = useMergeRefs( [ forwardedRef, validityTargetRef ] );

	return (
		<ControlWithError
			className="dataviews-validated-control"
			required={ required }
			markWhenOptional={ markWhenOptional }
			customValidity={ customValidity }
			getValidityTarget={ () => validityTargetRef.current }
		>
			<NumberControl
				ref={ mergedRefs }
				__unstableStateReducer={ keepEmptyValue }
				{ ...restProps }
			/>
		</ControlWithError>
	);
};

export const ValidatedNumberControl: React.ForwardRefExoticComponent<
	React.PropsWithoutRef< ValidatedNumberControlProps > &
		React.RefAttributes< HTMLInputElement >
> = forwardRef( UnforwardedValidatedNumberControl );
ValidatedNumberControl.displayName = 'ValidatedNumberControl';
