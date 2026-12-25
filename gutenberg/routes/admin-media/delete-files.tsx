import { UsesBeforeDelete, useUsesOfItems } from '@wordpress/admin-ui';
import { QuestionForm } from '../admin-screen/confirm-dialog';
import { getFileQuestion } from './media-actions';

/**
 * What is in the dialog before files are deleted: from where they disappear.
 *
 * @param props
 * @param props.files      The files.
 * @param props.label      The name of the action.
 * @param props.closeModal Closes the dialog.
 * @param props.onConfirm  Deletes the files.
 */
export function DeleteFiles( {
	files,
	label,
	closeModal,
	onConfirm,
}: {
	files: { id: string; title: string }[];
	label: string;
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
		<QuestionForm
			{ ...getFileQuestion(
				files.map( ( { title } ) => title ),
				label
			) }
			// Nobody should delete something before they see its uses.
			isWaiting={ ! uses }
			closeModal={ closeModal }
			onConfirm={ onConfirm }
		>
			<UsesBeforeDelete items={ items } uses={ uses } />
		</QuestionForm>
	);
}
