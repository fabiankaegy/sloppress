import { createRoot, useState } from '@wordpress/element';
import type { Attachment } from '../../utils/types';
import { MediaUploadModal } from '../media-upload-modal';
import type { CropSize } from './crop-image';
import { CropDialog } from './crop-dialog';

export interface ChooseImageOptions {
	/** The title of the dialog. */
	title?: string;
	/** What its button says that it does. */
	buttonLabel?: string;
	/** The ID of the current image. */
	value?: number;
	/** The size that the image has to have. Another one is cropped. */
	crop?: CropSize;
}

function ChooseImage( {
	title,
	buttonLabel,
	value,
	crop,
	onDone,
}: ChooseImageOptions & { onDone: ( image?: Attachment ) => void } ) {
	const [ chosen, setChosen ] = useState< Attachment >();
	if ( crop && chosen ) {
		return (
			<CropDialog
				image={ chosen }
				size={ crop }
				onBack={ () => setChosen( undefined ) }
				onClose={ () => onDone() }
				onCrop={ onDone }
			/>
		);
	}
	return (
		<MediaUploadModal
			isOpen
			allowedTypes={ [ 'image' ] }
			title={ title }
			buttonLabel={ buttonLabel }
			value={ value }
			onClose={ () => onDone() }
			onSelect={ ( media ) => {
				const image = media as Attachment & Partial< CropSize >;
				if (
					crop &&
					( image.width !== crop.width ||
						image.height !== crop.height )
				) {
					setChosen( image );
				} else {
					onDone( image );
				}
			} }
		/>
	);
}

/**
 * Opens the media library to choose an image. It is for forms that are not made with React.
 *
 * @param options What the image is for.
 * @return Resolves with the image, or with undefined when someone closes the dialog.
 */
export function chooseImage(
	options: ChooseImageOptions
): Promise< Attachment | undefined > {
	const container = document.createElement( 'div' );
	document.body.append( container );
	const root = createRoot( container );
	return new Promise( ( resolve ) => {
		root.render(
			<ChooseImage
				{ ...options }
				onDone={ ( image ) => {
					root.unmount();
					container.remove();
					resolve( image );
				} }
			/>
		);
	} );
}
