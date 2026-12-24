import {
	Button as WCButton,
	DropZone as WCDropZone,
	FormFileUpload as WCFormFileUpload,
} from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { __, _n, sprintf } from '@wordpress/i18n';
import {
	privateApis as mediaUtilsPrivateApis,
	uploadMedia,
} from '@wordpress/media-utils';
import { store as noticesStore } from '@wordpress/notices';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { AdminScreen } from '../admin-screen/types';

const { UploadStatusPopover, useUploadStatus } = unlock(
	mediaUtilsPrivateApis
);

/**
 * Uploads the files that the user picks or drops, and updates the library after.
 *
 * @param screen     The screen.
 * @param onUploaded Called with the IDs of the new files.
 * @return What the header shows, and the area that takes files.
 */
export function useUploads(
	screen: AdminScreen,
	onUploaded: ( ids: string[] ) => void
) {
	const { createSuccessNotice } = useDispatch( noticesStore );
	const { uploadingFiles, registerBatch, dismissError, clearCompleted } =
		useUploadStatus( {
			onBatchComplete: async ( attachments: { id?: number }[] ) => {
				clearCompleted();
				if ( ! attachments.length ) {
					return;
				}
				await screen.submit( window.location.href );
				void createSuccessNotice(
					sprintf(
						/* translators: %s: Number of files. */
						_n(
							'%s file uploaded.',
							'%s files uploaded.',
							attachments.length
						),
						attachments.length.toLocaleString()
					),
					{ type: 'snackbar' }
				);
				onUploaded( attachments.map( ( { id } ) => String( id ) ) );
			},
		} );
	const upload = ( files: File[] ) => {
		if ( files.length ) {
			uploadMedia( {
				filesList: files,
				maxUploadFileSize: screen.data.maxUploadSize,
				...registerBatch( files ),
			} );
		}
	};

	return {
		actions: (
			<>
				<UploadStatusPopover
					uploadingFiles={ uploadingFiles }
					onDismissError={ dismissError }
				/>
				<WCFormFileUpload
					multiple
					onChange={ ( { currentTarget } ) => {
						upload( Array.from( currentTarget.files ?? [] ) );
						// Picking the same file again is a change too.
						currentTarget.value = '';
					} }
					render={ ( { openFileDialog } ) => (
						<WCButton
							variant="primary"
							size="compact"
							onClick={ openFileDialog }
						>
							{ __( 'Upload files' ) }
						</WCButton>
					) }
				/>
			</>
		),
		dropZone: (
			<WCDropZone
				label={ __( 'Drop files to upload' ) }
				onFilesDrop={ upload }
			/>
		),
	};
}
