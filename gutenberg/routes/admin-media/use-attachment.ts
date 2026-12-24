import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { Form } from '@wordpress/dataviews';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { decodeEntities } from '@wordpress/html-entities';
import type { Media } from '@wordpress/media-editor';
import { unlock } from '@wordpress/routes-lock-unlock';
import { useViewConfig } from '@wordpress/views';

const { usePostFields } = unlock( editorPrivateApis );

const VIEW_CONFIG_FIELDS = [ 'form' ];

/**
 * Returns the title of a file.
 *
 * @param media       The record of the attachment.
 * @param media.title Its title.
 */
export function getTitle( { title }: Media ): string {
	return decodeEntities(
		( typeof title === 'string' ? title : title?.raw ) ?? ''
	);
}

/**
 * Returns a file with the changes of the user, and the form for it. Plugins add to both
 * with `wp_register_entity_fields()` and the view configuration.
 *
 * @param id The ID of the attachment.
 * @return The record, the fields and the form.
 */
export function useAttachment( id: number ) {
	const fields = usePostFields( { postType: 'attachment' } );
	const { form }: { form?: Form } = useViewConfig( {
		kind: 'postType',
		name: 'attachment',
		fields: VIEW_CONFIG_FIELDS,
	} );
	const record = useSelect(
		( select ) => {
			const args = [ 'postType', 'attachment', id ] as const;
			const {
				getEditedEntityRecord,
				getEntityRecord,
				hasFinishedResolution,
			} = select( coreStore );
			// The fields show the names of the author and the post.
			getEntityRecord( ...args, { _embed: 'author,wp:attached-to' } );
			return {
				media: getEditedEntityRecord( ...args ) as Media | undefined,
				isLoaded: hasFinishedResolution( 'getEntityRecord', [
					...args,
				] ),
			};
		},
		[ id ]
	);
	return { ...record, fields, form };
}
