import type { ReactNode } from 'react';
import type { DataFormControlProps } from '@wordpress/dataviews';
import { useRef } from '@wordpress/element';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	ControlWithError,
} from '@wordpress/ui';
import styles from './style.module.css';

const FOCUSABLE =
	'button:not(:disabled), input, [tabindex]:not([tabindex="-1"])';

/**
 * Returns the message of the first rule that a value breaks. The browser has a
 * message for a value that is missing.
 *
 * @param validity The validity of the field.
 */
export function getProblem(
	validity: DataFormControlProps< any >[ 'validity' ]
) {
	const { children, ...rules } = validity ?? {};
	const problem = Object.values( rules ).find(
		( rule ) => rule && rule.type !== 'valid' && rule.message
	);
	return problem as
		{ type: 'invalid' | 'validating'; message: string } | undefined;
}

function Control( {
	label,
	children,
}: {
	label: string;
	children: ( label: string ) => ReactNode;
} ) {
	return <div>{ children( label ) }</div>;
}

/**
 * Shows the message of a field below a control that is not an input.
 *
 * @param props
 * @param props.field            The field.
 * @param props.validity         Its validity.
 * @param props.markWhenOptional Whether to mark optional fields instead of required ones.
 * @param props.hasValue         Whether the field has a value.
 * @param props.children         Renders the control with the given label.
 */
export function Validated( {
	field,
	validity,
	markWhenOptional,
	hasValue,
	children,
}: Pick<
	DataFormControlProps< any >,
	'field' | 'validity' | 'markWhenOptional'
> & {
	hasValue: boolean;
	children: ( label: string ) => ReactNode;
} ) {
	const controlRef = useRef< HTMLDivElement >( null );
	const validityTargetRef = useRef< HTMLInputElement >( null );
	const isRequired = !! field.isValid.required;
	const getInteractiveTarget = () =>
		controlRef.current?.querySelector< HTMLElement >( FOCUSABLE );

	return (
		<div className={ styles.validated }>
			<ControlWithError
				ref={ controlRef }
				required={ isRequired }
				markWhenOptional={ markWhenOptional }
				customValidity={ getProblem( validity ) }
				getValidityTarget={ () => validityTargetRef.current }
				getInteractiveTarget={ getInteractiveTarget }
			>
				<Control label={ field.label }>{ children }</Control>
			</ControlWithError>
			<input
				ref={ validityTargetRef }
				className={ styles[ 'validity-target' ] }
				required={ isRequired }
				value={ hasValue ? 'hasvalue' : '' }
				tabIndex={ -1 }
				aria-hidden="true"
				onChange={ () => {} }
				onFocus={ () => getInteractiveTarget()?.focus() }
			/>
		</div>
	);
}
