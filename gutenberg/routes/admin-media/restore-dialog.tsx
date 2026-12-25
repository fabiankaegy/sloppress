import { __ } from '@wordpress/i18n';
import { ConfirmDialog } from '../admin-screen/confirm-dialog';
import { getQuestion } from '../admin-screen/questions';
import { changeImage } from './change-image';
import type { FileData } from './types';

/**
 * Asks before an image goes back to how it was uploaded.
 *
 * @param props
 * @param props.file      The image.
 * @param props.onClose   Closes the dialog.
 * @param props.onRestore Shows the original, with a message.
 * @param props.onError   Shows why it did not work.
 */
export function RestoreDialog( {
	file,
	onClose,
	onRestore,
	onError,
}: {
	file: FileData;
	onClose: () => void;
	onRestore: ( message: string ) => Promise< void >;
	onError: ( message: string ) => void;
} ) {
	return (
		<ConfirmDialog
			title={ getQuestion( __( 'Restore original' ) ) }
			label={ __( 'Restore original' ) }
			isDestructive
			text={ __(
				'The image goes back to how it was uploaded. Your changes to it are lost.'
			) }
			onClose={ onClose }
			onConfirm={ () => {
				changeImage( file, { do: 'restore' } )
					.then( () => onRestore( __( 'Original image restored.' ) ) )
					.catch( ( { message } ) => onError( message ) );
			} }
		/>
	);
}
