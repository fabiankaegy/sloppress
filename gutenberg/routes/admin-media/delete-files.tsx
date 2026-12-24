import { UsesBeforeDelete, useUsesOfItems } from '@wordpress/admin-ui';
import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';
import { CANNOT_BE_UNDONE } from '../admin-screen/questions';

/**
 * Asks before files are deleted, and says from where they disappear.
 *
 * @param props
 * @param props.files      The files.
 * @param props.label      The text of the button.
 * @param props.closeModal Closes the dialog.
 * @param props.onConfirm  Deletes the files.
 */
export function DeleteFiles( {
	files,
	label = __( 'Delete' ),
	closeModal,
	onConfirm,
}: {
	files: { id: string; title: string }[];
	label?: string;
	closeModal?: () => void;
	onConfirm: () => void;
} ) {
	const items = files.map( ( { id, title } ) => ( {
		type: 'attachment',
		id,
		title,
	} ) );
	const uses = useUsesOfItems( items );
	return (
		<ActionDialog
			label={ label }
			isDestructive
			// Nobody should delete something before they see its uses.
			isDisabled={ ! uses }
			closeModal={ closeModal }
			onConfirm={ onConfirm }
		>
			<UsesBeforeDelete items={ items } uses={ uses } />
			<Text>{ CANNOT_BE_UNDONE() }</Text>
		</ActionDialog>
	);
}
