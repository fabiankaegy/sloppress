import type { Action } from '@wordpress/dataviews';
import { __, sprintf } from '@wordpress/i18n';
import { closeSmall, rotateRight } from '@wordpress/icons';
import { Progress } from '@wordpress/ui';
import type { Row } from '../admin-screen/types';
import type { Upload } from './use-uploads';

/**
 * The name of a file in the table while it uploads, with the progress or what went wrong in
 * the place of what is below the name later.
 *
 * @param props
 * @param props.upload The upload.
 */
export function UploadTitle( {
	upload: { file, progress, problem, attachment },
}: {
	upload: Upload;
} ) {
	return (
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
}

/**
 * Returns the actions for files in the table that are not uploaded.
 *
 * @param retry   Sends a file again.
 * @param dismiss Cancels an upload, or takes it away.
 */
export const getUploadActions = (
	retry: ( upload: Upload ) => void,
	dismiss: ( upload: Upload ) => void
): Action< Row >[] => {
	const remove = ( [ { upload } ]: Row[] ) => dismiss( upload! );
	return [
		{
			id: 'retry-upload',
			label: __( 'Try again' ),
			icon: rotateRight,
			isPrimary: true,
			isEligible: ( { upload } ) => !! upload?.canRetry,
			callback: ( [ { upload } ] ) => retry( upload! ),
		},
		{
			id: 'cancel-upload',
			label: __( 'Cancel upload' ),
			icon: closeSmall,
			isPrimary: true,
			isEligible: ( { upload } ) =>
				!! upload && ! upload.problem && ! upload.attachment,
			callback: remove,
		},
		{
			id: 'remove-upload',
			label: __( 'Remove' ),
			icon: closeSmall,
			isPrimary: true,
			isEligible: ( { upload } ) => !! upload?.problem,
			callback: remove,
		},
	];
};
