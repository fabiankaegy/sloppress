import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import type { ReactNode } from 'react';

/**
 * The dialog of an action.
 *
 * @param props
 * @param props.label         The text of the button.
 * @param props.isDisabled    Whether something is missing.
 * @param props.isDestructive Whether it deletes something.
 * @param props.closeModal    Closes the dialog.
 * @param props.onConfirm     Runs the action.
 * @param props.children      The content.
 */
export function ActionDialog( {
	label,
	isDisabled = false,
	isDestructive,
	closeModal,
	onConfirm,
	children,
}: {
	label: string;
	isDisabled?: boolean;
	isDestructive?: boolean;
	closeModal?: () => void;
	onConfirm: () => Promise< void >;
	children: ReactNode;
} ) {
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<form
			onSubmit={ async ( event ) => {
				event.preventDefault();
				setIsBusy( true );
				await onConfirm();
				closeModal?.();
			} }
		>
			<Stack direction="column" gap="xl">
				{ children }
				<Stack direction="row" gap="sm" justify="flex-end">
					<WCButton
						__next40pxDefaultSize
						variant="tertiary"
						onClick={ closeModal }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						isDestructive={ isDestructive }
						isBusy={ isBusy }
						disabled={ isBusy || isDisabled }
						accessibleWhenDisabled
					>
						{ label }
					</WCButton>
				</Stack>
			</Stack>
		</form>
	);
}
