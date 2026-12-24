import { UsesOfItems, useUsesOfItems } from '@wordpress/admin-ui';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';

/**
 * Asks before files are deleted, and starts with where they are used.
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
			<UsesOfItems items={ items } uses={ uses } />
			<Text>
				{ sprintf(
					/* translators: %d: Number of files. */
					_n(
						'You are about to permanently delete %d file. Posts that use it will no longer show it. This cannot be undone.',
						'You are about to permanently delete %d files. Posts that use them will no longer show them. This cannot be undone.',
						files.length
					),
					files.length
				) }
			</Text>
		</ActionDialog>
	);
}
