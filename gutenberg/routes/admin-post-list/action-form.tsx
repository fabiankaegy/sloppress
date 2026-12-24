import type { RenderModalProps } from '@wordpress/dataviews';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { InputControl, Text } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { ActionDialog } from '../admin-screen/action-dialog';

/** What an action on a template, a pattern or a category asks for. */
export interface ActionParts< T > {
	icon?: ReactNode;
	/** What to confirm before the action runs. */
	getQuestion?: ( items: T[] ) => string;
	submitLabel?: string;
	/** Whether it deletes something for good. */
	isDestructive?: boolean;
	/** The input for the new value. */
	input?: {
		label: string;
		getValue: ( item: T ) => string;
	};
	getMessage: ( items: T[] ) => string;
}

/**
 * The form of an action that asks for something first.
 *
 * @param props
 * @param props.items      The items.
 * @param props.closeModal Closes the dialog.
 * @param props.parts      The parts of the action.
 * @param props.run        Runs the action.
 * @param props.children   What someone should know before.
 * @param props.isWaiting  Whether that is not there yet.
 */
export function ActionForm< T >( {
	items,
	closeModal,
	parts,
	run,
	children,
	isWaiting,
}: RenderModalProps< T > & {
	parts: Omit< ActionParts< T >, 'getMessage' >;
	run: ( items: T[], value?: string ) => void;
	children?: ReactNode;
	isWaiting?: boolean;
} ) {
	const { getQuestion, input, submitLabel, isDestructive } = parts;
	const [ value, setValue ] = useState(
		() => input?.getValue( items[ 0 ] ) ?? ''
	);
	return (
		<ActionDialog
			label={ submitLabel ?? __( 'Save' ) }
			isDestructive={ isDestructive }
			isDisabled={ isWaiting }
			closeModal={ closeModal }
			onConfirm={ () => run( items, input && value ) }
		>
			{ getQuestion && <Text>{ getQuestion( items ) }</Text> }
			{ children }
			{ input && (
				<InputControl
					label={ input.label }
					value={ value }
					onValueChange={ setValue }
					required
				/>
			) }
		</ActionDialog>
	);
}
