import { UsesBeforeDelete, useUsesOfItems } from '@wordpress/admin-ui';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { ActionDialog } from '../admin-screen/action-dialog';

type File = { id: string; title: string };

/**
 * Returns the title of the question before files are deleted.
 *
 * @param files The files.
 */
export const getDeleteTitle = ( files: File[] ) =>
	files.length === 1
		? sprintf(
				/* translators: %s: The title of a file. */
				__( 'Delete "%s"?' ),
				files[ 0 ].title
			)
		: sprintf(
				/* translators: %d: Number of files. */
				_n( 'Delete %d file?', 'Delete %d files?', files.length ),
				files.length
			);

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
	files: File[];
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
			<Text>{ __( 'This cannot be undone.' ) }</Text>
		</ActionDialog>
	);
}
