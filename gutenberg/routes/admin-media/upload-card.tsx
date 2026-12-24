import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { closeSmall, rotateRight } from '@wordpress/icons';
// Only this part, because the others are for the data of the editor.
import UploadOverlay from '../../packages/media-fields/src/upload_overlay';
import type { Upload } from './use-uploads';

/**
 * What is on the card of a file that is not uploaded: the state, why it did not work, and what
 * to do about it. The dialog to choose media has the same state on its cards.
 *
 * @param props
 * @param props.upload    The upload.
 * @param props.onRetry   Sends the file again.
 * @param props.onDismiss Cancels the upload, or takes away one that did not work.
 */
export function UploadCard( {
	upload,
	onRetry,
	onDismiss,
}: {
	upload: Upload;
	onRetry: ( upload: Upload ) => void;
	onDismiss: ( upload: Upload ) => void;
} ) {
	const { file, progress, problem, canRetry } = upload;
	return (
		<span
			className={ `admin-app__upload-card ${ problem ? 'is-problem' : '' }`.trim() }
			role="group"
			aria-label={ file.name }
		>
			<span className="admin-app__upload-state">
				<UploadOverlay hasFailed={ !! problem } progress={ progress } />
			</span>
			{ problem && (
				<span className="admin-app__upload-problem" role="alert">
					<strong dir="auto">{ file.name }</strong>
					{ problem }
				</span>
			) }
			<span className="admin-app__upload-buttons">
				{ canRetry && (
					<WCButton
						size="small"
						icon={ rotateRight }
						label={ __( 'Try again' ) }
						onClick={ () => onRetry( upload ) }
					/>
				) }
				<WCButton
					size="small"
					icon={ closeSmall }
					label={ problem ? __( 'Remove' ) : __( 'Cancel upload' ) }
					onClick={ () => onDismiss( upload ) }
				/>
			</span>
		</span>
	);
}
