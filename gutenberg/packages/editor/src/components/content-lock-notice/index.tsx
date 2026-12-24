import { useSelect } from '@wordpress/data';
import { Notice } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';

/**
 * Says why the content is locked, above the canvas.
 */
export default function ContentLockNotice() {
	const message = useSelect(
		( select ) =>
			unlock( select( editorStore ) ).getPostContentLockMessage(),
		[]
	);

	return (
		message && (
			<Notice.Root
				key={ message }
				className="editor-content-lock-notice"
				intent="info"
				spokenMessage={ message }
			>
				<Notice.Description>{ message }</Notice.Description>
			</Notice.Root>
		)
	);
}
