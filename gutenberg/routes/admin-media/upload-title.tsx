import { __, sprintf } from '@wordpress/i18n';
import { Progress } from '@wordpress/ui';
import { UploadButtons } from './upload-card';
import type { Upload } from './use-uploads';

/**
 * The name of a file in the table while it uploads, with the progress or what went wrong in
 * the place of what is below the name later.
 *
 * @param props
 * @param props.upload    The upload.
 * @param props.onRetry   Sends the file again.
 * @param props.onDismiss Cancels the upload, or takes away one that did not work.
 */
export function UploadTitle( {
	upload,
	onRetry,
	onDismiss,
}: {
	upload: Upload;
	onRetry: ( upload: Upload ) => void;
	onDismiss: ( upload: Upload ) => void;
} ) {
	const { file, progress, problem, attachment } = upload;
	const title = (
		<span className="admin-app__title">
			<span dir="auto">{ attachment?.title || file.name }</span>
			<span
				className="admin-app__title-detail admin-app__upload-detail"
				role={ problem ? 'alert' : undefined }
			>
				{ problem ?? attachment?.filename ?? (
					<Progress.Root
						value={ progress < 100 ? progress : null }
						aria-label={ sprintf(
							/* translators: %s: Name of a file. */
							__( 'Uploading %s' ),
							file.name
						) }
					>
						<Progress.Track>
							<Progress.Indicator />
						</Progress.Track>
					</Progress.Root>
				) }
			</span>
		</span>
	);
	return attachment ? (
		title
	) : (
		<span className="admin-app__upload-title">
			{ title }
			<UploadButtons
				upload={ upload }
				onRetry={ onRetry }
				onDismiss={ onDismiss }
			/>
		</span>
	);
}
