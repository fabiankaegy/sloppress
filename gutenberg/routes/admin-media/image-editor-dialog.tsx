'use client';

import { Button as WCButton, Modal } from '@wordpress/components';
import { lazy, Suspense, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { RestoreDialog } from './restore-dialog';
import type { FileData } from './types';

const ImageEditor = lazy( () => import( './image-editor' ) );

/**
 * The image editor on top of the library, which stays as it is.
 *
 * @param props
 * @param props.file    The image.
 * @param props.onClose Closes the editor.
 * @param props.onSave  Shows the changed image, with a message.
 * @param props.onError Shows why something did not work.
 */
export function ImageEditorDialog( {
	file,
	onClose,
	onSave,
	onError,
}: {
	file: FileData;
	onClose: () => void;
	onSave: ( message: string ) => Promise< void >;
	onError: ( message: string ) => void;
} ) {
	const [ isRestoring, setIsRestoring ] = useState( false );
	return (
		<Modal
			title={ __( 'Edit image' ) }
			className="admin-app__image-dialog"
			isFullScreen
			shouldCloseOnClickOutside={ false }
			onRequestClose={ onClose }
			headerActions={
				file.imageEditor?.canRestore && (
					<WCButton
						variant="tertiary"
						size="compact"
						onClick={ () => setIsRestoring( true ) }
					>
						{ __( 'Restore original' ) }
					</WCButton>
				)
			}
		>
			<Suspense fallback={ <div className="admin-app__stage" /> }>
				<ImageEditor
					file={ file }
					onCancel={ onClose }
					onSave={ onSave }
				/>
			</Suspense>
			{ isRestoring && (
				<RestoreDialog
					file={ file }
					onClose={ () => setIsRestoring( false ) }
					onRestore={ onSave }
					onError={ onError }
				/>
			) }
		</Modal>
	);
}
