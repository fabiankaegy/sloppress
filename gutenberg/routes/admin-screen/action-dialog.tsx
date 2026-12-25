import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import type { ReactNode } from 'react';

/**
 * The button that closes a dialog. It has no color, because that of the scheme can be
 * the red of what deletes.
 *
 * @param props
 * @param props.onClick Closes the dialog.
 */
export const CancelButton = ( { onClick }: { onClick?: () => void } ) => (
	<WCButton
		__next40pxDefaultSize
		variant="secondary"
		className="admin-app__cancel"
		onClick={ onClick }
	>
		{ __( 'Cancel' ) }
	</WCButton>
);

/**
 * The dialog of an action.
 *
 * @param props
 * @param props.label         The text of the button.
 * @param props.isDisabled    Whether something is missing.
 * @param props.isDestructive Whether it deletes something.
 * @param props.closeModal    Closes the dialog.
 * @param props.onConfirm     Runs the action. The dialog stays open until it is done, and when it returns false.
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
	onConfirm: () => Promise< boolean | void > | void;
	children: ReactNode;
} ) {
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<form
			onSubmit={ async ( event ) => {
				event.preventDefault();
				setIsBusy( true );
				if ( ( await onConfirm() ) === false ) {
					setIsBusy( false );
				} else {
					closeModal?.();
				}
			} }
		>
			<Stack direction="column" gap="xl">
				{ children }
				<Stack direction="row" gap="sm" justify="flex-end">
					<CancelButton onClick={ closeModal } />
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
