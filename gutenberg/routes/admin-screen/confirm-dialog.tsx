import { Modal } from '@wordpress/components';
import { Text } from '@wordpress/ui';
import { ActionDialog } from './action-dialog';
import type { Question } from './questions';

/** What the dialog of a question needs next to its texts. */
interface Answer {
	/** Closes the dialog. */
	closeModal?: () => void;
	/** Runs the action. The dialog stays open until it is done, and when it returns false. */
	onConfirm: () => Promise< boolean | void > | void;
}

/**
 * What is below the question, for a dialog that has the title already, such as the one
 * of an action in a list.
 *
 * @param props
 * @param props.text          What is going to happen.
 * @param props.label         The text of the button.
 * @param props.isDestructive Whether it deletes something.
 * @param props.closeModal    Closes the dialog.
 * @param props.onConfirm     Runs the action.
 */
export function QuestionForm( {
	text,
	label,
	isDestructive,
	closeModal,
	onConfirm,
}: Omit< Question, 'title' > & Answer ) {
	return (
		<ActionDialog
			label={ label }
			isDestructive={ isDestructive }
			closeModal={ closeModal }
			onConfirm={ onConfirm }
		>
			<Text>{ text }</Text>
		</ActionDialog>
	);
}

/**
 * Asks before an action. Where "Undo" works, there is no question.
 *
 * @param props
 * @param props.title   The question.
 * @param props.onClose Closes the dialog.
 */
export function ConfirmDialog( {
	title,
	onClose,
	...props
}: Question & Pick< Answer, 'onConfirm' > & { onClose: () => void } ) {
	return (
		<Modal
			title={ title }
			size="small"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<QuestionForm { ...props } closeModal={ onClose } />
		</Modal>
	);
}
