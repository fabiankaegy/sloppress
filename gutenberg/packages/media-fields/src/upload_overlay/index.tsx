import { __ } from '@wordpress/i18n';
import { caution } from '@wordpress/icons';
import { Icon, Progress, Spinner } from '@wordpress/ui';

interface UploadOverlayProps {
	/** Whether the upload went wrong. */
	hasFailed?: boolean;
	/** How much of the file is on the server, up to 100, when that is known. */
	progress?: number;
}

/**
 * Shows the state of an upload over the thumbnail of a file.
 *
 * It has no buttons, because the card of a file can be an `option`, which must
 * not contain any. Its parent needs a `position`.
 *
 * @param props
 * @param props.hasFailed Whether the upload went wrong.
 * @param props.progress  How much of the file is on the server, up to 100.
 */
export default function UploadOverlay( {
	hasFailed,
	progress,
}: UploadOverlayProps ) {
	// After the last byte, the server still makes the smaller sizes.
	const isProgressKnown = progress !== undefined && progress < 100;
	return (
		<span
			className="media-fields-upload-overlay"
			data-failed={ hasFailed ? '' : undefined }
		>
			{ hasFailed && (
				<>
					<Icon icon={ caution } />
					{ __( 'Not uploaded' ) }
				</>
			) }
			{ ! hasFailed && ! isProgressKnown && <Spinner /> }
			{ ! hasFailed && isProgressKnown && (
				<Progress.Root
					className="media-fields-upload-overlay__progress"
					value={ progress }
					aria-label={ __( 'Uploading' ) }
				>
					<Progress.Track>
						<Progress.Indicator />
					</Progress.Track>
				</Progress.Root>
			) }
		</span>
	);
}
