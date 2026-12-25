import type { ReactNode } from 'react';
import { useRef } from '@wordpress/element';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components
	ControlWithError,
	Fieldset,
} from '@wordpress/ui';
import type { Field } from '../../types';
import type { ValidatedControlProps } from './types';

type FieldsetProps = {
	label: ReactNode;
	hideLabelFromVision?: boolean;
	description?: Field< any >[ 'description' ];
	disabled?: boolean;
	children: ReactNode;
};

type ValidatedFieldsetProps = FieldsetProps &
	ValidatedControlProps & {
		/**
		 * Whether there is a value, for `required`.
		 */
		hasValue: boolean;
	};

const FOCUSABLE = 'button, input, select, textarea, [contenteditable]';

function LabelledFieldset( {
	label,
	hideLabelFromVision,
	description,
	disabled,
	children,
}: FieldsetProps ) {
	return (
		<Fieldset.Root disabled={ disabled }>
			<Fieldset.Legend hideFromVision={ hideLabelFromVision }>
				{ label }
			</Fieldset.Legend>
			{ typeof description === 'string' && (
				<Fieldset.Description>{ description }</Fieldset.Description>
			) }
			{ typeof description === 'object' && (
				<Fieldset.Details>{ description }</Fieldset.Details>
			) }
			{ children }
		</Fieldset.Root>
	);
}

/**
 * A control that consists of several others, with one message for all of them.
 *
 * @param props
 * @param props.required         Whether there has to be a value.
 * @param props.markWhenOptional Whether to mark it when it is not required.
 * @param props.customValidity   The message to show.
 * @param props.hasValue         Whether there is a value.
 */
export function ValidatedFieldset( {
	required,
	markWhenOptional,
	customValidity,
	hasValue,
	...props
}: ValidatedFieldsetProps ) {
	const wrapperRef = useRef< HTMLDivElement >( null );
	const validityTargetRef = useRef< HTMLInputElement >( null );
	const getInteractiveTarget = () => {
		const elements = [
			...( wrapperRef.current?.querySelectorAll< HTMLElement >(
				FOCUSABLE
			) ?? [] ),
		].filter( ( element ) => element !== validityTargetRef.current );
		// The button that adds a value comes last.
		return elements.at( -1 );
	};

	return (
		<div
			ref={ wrapperRef }
			className="dataviews-validated-control__wrapper-with-error-delegate"
		>
			<ControlWithError
				className="dataviews-validated-control"
				required={ required }
				markWhenOptional={ markWhenOptional }
				customValidity={ customValidity }
				getValidityTarget={ () => validityTargetRef.current }
				getInteractiveTarget={ getInteractiveTarget }
			>
				<LabelledFieldset { ...props } />
			</ControlWithError>
			<input
				className="dataviews-validated-control__error-delegate"
				type="text"
				ref={ validityTargetRef }
				required={ required }
				value={ hasValue ? 'hasvalue' : '' }
				tabIndex={ -1 }
				aria-hidden="true"
				onChange={ () => {} }
				onFocus={ () => getInteractiveTarget()?.focus() }
			/>
		</div>
	);
}
