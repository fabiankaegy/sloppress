import { Button as WCButton } from '@wordpress/components';
import { DataForm } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import { __, sprintf } from '@wordpress/i18n';
import {
	altTextField,
	captionField,
	filesizeField,
	mediaThumbnailField,
} from '@wordpress/media-fields';
import { Text } from '@wordpress/ui';
import type { RestAttachment } from '../../utils/types';
import type { Upload } from './use-uploads';

/** What a block takes over from a file. The rest is in the media library. */
const FIELDS = [
	{
		...altTextField,
		label: __( 'Alternative text' ),
		description: __(
			'Describe the purpose of the image. Leave empty if the image is purely decorative.'
		),
	},
	captionField,
] as Field< RestAttachment >[];
const FIXED_FIELDS = FIELDS.map( ( field ) => ( {
	...field,
	description: undefined,
	readOnly: true,
} ) );
const FORM = {
	layout: { type: 'regular' as const, labelPosition: 'top' as const },
	fields: [ 'alt_text', 'caption' ],
};

const MediaThumbnail = mediaThumbnailField.render as React.ComponentType< any >;

/**
 * Returns the facts about a file that help to choose the right one.
 *
 * @param item The file.
 */
function getFacts( item: RestAttachment ) {
	const { width, height } = ( item.media_details ?? {} ) as {
		width?: number;
		height?: number;
	};
	return [
		width &&
			height &&
			/* translators: 1: Width in pixels. 2: Height in pixels. */
			sprintf( __( '%1$d × %2$d' ), width, height ),
		filesizeField.getValue?.( { item: item as any } ),
	].filter( Boolean ) as string[];
}

/**
 * The file that was chosen last, with the texts that people write for it.
 *
 * @param props
 * @param props.item      The file. An upload has what the browser knows about it.
 * @param props.upload    Its upload, if it is one.
 * @param props.position  Its place, when several files are chosen.
 * @param props.count     How many files are chosen.
 * @param props.isUnsaved Whether the server did not save the texts.
 * @param props.onChange  Gets what someone has changed.
 * @param props.onSave    Saves it.
 * @param props.onRetry   Uploads it again.
 * @param props.onRemove  Removes the upload.
 */
export function Details( {
	item,
	upload,
	position,
	count,
	isUnsaved,
	onChange,
	onSave,
	onRetry,
	onRemove,
}: {
	item?: RestAttachment & { permissions?: { update?: boolean } };
	upload?: Upload;
	position?: number;
	count: number;
	isUnsaved: boolean;
	onChange: ( values: Partial< RestAttachment > ) => void;
	onSave: () => void;
	onRetry: () => void;
	onRemove: () => void;
} ) {
	const canEdit = upload ? ! upload.error : item?.permissions?.update;
	if ( ! item ) {
		return (
			<Text
				render={ <p /> }
				className="media-upload-modal__details-empty"
			>
				{ __( 'Choose a file to see its details.' ) }
			</Text>
		);
	}
	return (
		<>
			<div className="media-upload-modal__preview">
				<MediaThumbnail
					item={ item }
					field={ mediaThumbnailField }
					config={ { sizes: '600px' } }
				/>
			</div>
			<div className="media-upload-modal__facts">
				{ position && (
					<Text render={ <p /> } variant="body-sm">
						{ sprintf(
							/* translators: 1: The place of a file. 2: Number of chosen files. */
							__( '%1$d of %2$d' ),
							position,
							count
						) }
					</Text>
				) }
				<Text render={ <h2 /> }>
					{ item.title.raw || item.title.rendered }
				</Text>
				<Text render={ <p /> } variant="body-sm">
					{ getFacts( item ).join( ' · ' ) }
				</Text>
			</div>
			{ upload?.error && (
				<div className="media-upload-modal__problem">
					<Text render={ <p /> }>{ upload.error }</Text>
					<WCButton
						variant="secondary"
						size="compact"
						onClick={ onRetry }
					>
						{ __( 'Try again' ) }
					</WCButton>
					<WCButton
						variant="tertiary"
						size="compact"
						onClick={ onRemove }
					>
						{ __( 'Remove' ) }
					</WCButton>
				</div>
			) }
			{ ! upload?.error && (
				<div onBlur={ onSave }>
					<DataForm
						data={ item }
						fields={ canEdit ? FIELDS : FIXED_FIELDS }
						form={ FORM }
						onChange={ onChange }
					/>
				</div>
			) }
			{ isUnsaved && (
				<div className="media-upload-modal__problem" role="alert">
					<Text render={ <p /> }>
						{ __( 'The texts could not be saved.' ) }
					</Text>
					<WCButton
						variant="secondary"
						size="compact"
						onClick={ onSave }
					>
						{ __( 'Try again' ) }
					</WCButton>
				</div>
			) }
		</>
	);
}
