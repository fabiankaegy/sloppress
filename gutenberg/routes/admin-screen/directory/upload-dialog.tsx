import { Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { upload as uploadIcon } from '@wordpress/icons';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { Icon, Stack, Text } from '@wordpress/ui';
import { ActionDialog } from '../action-dialog';
import type { Upload } from './types';

/**
 * Uploads a plugin or a theme.
 *
 * @param props
 * @param props.title   The title.
 * @param props.upload  Where the file goes.
 * @param props.submit  Sends it.
 * @param props.onClose Closes the dialog.
 */
export function UploadDialog( {
	title,
	upload,
	submit,
	onClose,
}: {
	title: string;
	upload: Upload;
	submit: AdminScreenState[ 'submit' ];
	onClose: () => void;
} ) {
	const [ file, setFile ] = useState< File >();
	const [ isOver, setIsOver ] = useState( false );
	return (
		<Modal
			title={ title }
			size="medium"
			focusOnMount="firstContentElement"
			onRequestClose={ onClose }
		>
			<ActionDialog
				label={ __( 'Install' ) }
				isDisabled={ ! file }
				closeModal={ onClose }
				onConfirm={ () => {
					const body = new FormData();
					body.set( '_wpnonce', upload.nonce );
					body.set( upload.field, file! );
					// The dialog stays open with a file that does not work.
					return submit( ( send ) =>
						send( upload.url, { method: 'POST', body } )
					);
				} }
			>
				<Text>{ upload.help }</Text>
				<div
					className={ `admin-app__drop-zone ${
						isOver ? 'is-over' : ''
					} ${ file ? 'has-file' : '' }`.trim() }
				>
					<Icon icon={ uploadIcon } />
					<Stack direction="column" gap="xs">
						<strong>
							{ file?.name ??
								__( 'Choose a .zip file, or drop it here' ) }
						</strong>
					</Stack>
					<input
						type="file"
						accept=".zip"
						aria-label={ upload.label }
						onChange={ ( { target } ) =>
							setFile( target.files?.[ 0 ] )
						}
						onDragEnter={ () => setIsOver( true ) }
						onDragLeave={ () => setIsOver( false ) }
						onDrop={ () => setIsOver( false ) }
					/>
				</div>
			</ActionDialog>
		</Modal>
	);
}
