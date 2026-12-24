import { Modal } from '@wordpress/components';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';

/**
 * Asks before something that can not be undone.
 *
 * @param props
 * @param props.title     The title, and the text of the button.
 * @param props.text      What is going to happen.
 * @param props.onClose   Closes the dialog.
 * @param props.onConfirm Does it.
 */
export function ConfirmDialog( {
	title,
	text,
	onClose,
	onConfirm,
}: {
	title: string;
	text: string;
	onClose: () => void;
	onConfirm: () => void;
} ) {
	return (
		<Modal title={ title } size="small" onRequestClose={ onClose }>
			<ActionDialog
				label={ title }
				isDestructive
				closeModal={ onClose }
				onConfirm={ async () => onConfirm() }
			>
				<Text>{ text }</Text>
			</ActionDialog>
		</Modal>
	);
}
