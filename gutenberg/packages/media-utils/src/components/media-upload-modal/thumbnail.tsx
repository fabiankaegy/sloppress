import { createContext, useContext } from '@wordpress/element';
import { mediaThumbnailField, UploadOverlay } from '@wordpress/media-fields';
import type { DataViewRenderFieldProps } from '@wordpress/dataviews';
import type { RestAttachment } from '../../utils/types';
import type { Upload } from './use-uploads';

/** What a card shows about its file, apart from the file. */
export const PickerContext = createContext< {
	uploads: Upload[];
	/** The chosen files in their order, when there can be several. */
	order?: string[];
} >( { uploads: [] } );

const MediaThumbnail = mediaThumbnailField.render as React.ComponentType<
	DataViewRenderFieldProps< any >
>;

/**
 * The image of a file, with its place in the order, and the state of its upload.
 *
 * @param props The props of a field.
 */
export function PickerThumbnail(
	props: DataViewRenderFieldProps< RestAttachment >
) {
	const { uploads, order } = useContext( PickerContext );
	const id = String( props.item.id );
	const upload = uploads.find( ( item ) => item.id === id );
	const place = ( order?.indexOf( id ) ?? -1 ) + 1;
	const isWaiting = upload && ! upload.attachment;
	return (
		<>
			<MediaThumbnail { ...props } />
			{ isWaiting && <UploadOverlay hasFailed={ !! upload.error } /> }
			{ !! place && (
				<span className="media-upload-modal__order">{ place }</span>
			) }
		</>
	);
}
