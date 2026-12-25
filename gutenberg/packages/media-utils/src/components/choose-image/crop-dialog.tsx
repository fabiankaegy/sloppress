import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	createImageEditorState,
	ImageEditorCanvas,
	useImageEditor,
} from '@wordpress/image-editor';
import { Notice } from '@wordpress/ui';
import type { Attachment } from '../../utils/types';
import { cropImage, type CropSize } from './crop-image';

/**
 * Asks which part of an image to use.
 *
 * @param props
 * @param props.image   The image.
 * @param props.size    The size that it gets.
 * @param props.onBack  Goes back to the library.
 * @param props.onClose Closes the dialog.
 * @param props.onCrop  Gets the new image.
 */
export function CropDialog( {
	image,
	size,
	onBack,
	onClose,
	onCrop,
}: {
	image: Attachment;
	size: CropSize;
	onBack: () => void;
	onClose: () => void;
	onCrop: ( image: Attachment ) => void;
} ) {
	const [ state, setState ] = useState( () =>
		createImageEditorState( { aspectRatio: size.width / size.height } )
	);
	const editor = useImageEditor( {
		state,
		onChange: setState,
		// WordPress only crops here.
		allowRotation: false,
		allowFlip: false,
		minCropSize: size,
	} );
	const [ isBusy, setIsBusy ] = useState( false );
	const [ problem, setProblem ] = useState( '' );

	const crop = async () => {
		setIsBusy( true );
		setProblem( '' );
		try {
			onCrop( await cropImage( image, state, size ) );
		} catch ( error ) {
			setProblem( ( error as Error ).message );
			setIsBusy( false );
		}
	};

	return (
		<Modal
			title={ __( 'Crop image' ) }
			onRequestClose={ onClose }
			overlayClassName="media-crop-dialog"
			size="large"
		>
			<div className="media-crop-dialog__canvas">
				<ImageEditorCanvas
					src={ image.url }
					controller={ editor }
					showGrid="interactive"
					focusOnMount
					disabled={ isBusy }
					onImageError={ () =>
						setProblem( __( 'The image could not be loaded.' ) )
					}
				/>
			</div>
			{ problem && (
				<Notice.Root intent="error">
					<Notice.Description>{ problem }</Notice.Description>
				</Notice.Root>
			) }
			<div className="media-crop-dialog__actions">
				<WCButton
					variant="tertiary"
					size="compact"
					disabled={ isBusy }
					accessibleWhenDisabled
					onClick={ onBack }
				>
					{ __( 'Choose another image' ) }
				</WCButton>
				<WCButton
					variant="primary"
					size="compact"
					isBusy={ isBusy }
					disabled={ isBusy || ! state.image }
					accessibleWhenDisabled
					onClick={ crop }
				>
					{ __( 'Crop image' ) }
				</WCButton>
			</div>
		</Modal>
	);
}
