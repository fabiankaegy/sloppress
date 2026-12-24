import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';

/**
 * The buttons at the end of a modal.
 *
 * @param props
 * @param props.label         The text of the button that does what the modal is for.
 * @param props.onConfirm     Called for that button. Without it, it submits the form.
 * @param props.onCancel      Closes the modal.
 * @param props.isBusy        Whether it is running.
 * @param props.isDisabled    Whether something is missing.
 * @param props.isDestructive Whether it deletes something.
 */
export function ModalActions( {
	label,
	onConfirm,
	onCancel,
	isBusy,
	isDisabled = false,
	isDestructive,
}: {
	label: string;
	onConfirm?: () => void;
	onCancel?: () => void;
	isBusy: boolean;
	isDisabled?: boolean;
	isDestructive?: boolean;
} ) {
	return (
		<Stack direction="row" justify="end" gap="sm">
			<WCButton
				__next40pxDefaultSize
				variant="tertiary"
				onClick={ onCancel }
			>
				{ __( 'Cancel' ) }
			</WCButton>
			<WCButton
				__next40pxDefaultSize
				variant="primary"
				type={ onConfirm ? 'button' : 'submit' }
				isDestructive={ isDestructive }
				isBusy={ isBusy }
				disabled={ isBusy || isDisabled }
				accessibleWhenDisabled
				onClick={ onConfirm }
			>
				{ label }
			</WCButton>
		</Stack>
	);
}
