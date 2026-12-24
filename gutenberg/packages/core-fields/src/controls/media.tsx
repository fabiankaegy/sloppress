import { store as coreStore, type Attachment } from '@wordpress/core-data';
import { resolveSelect, useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { privateApis as mediaUtilsPrivateApis } from '@wordpress/media-utils';
import { unlock } from '../lock-unlock';
import type { ConfigOf, Control } from './types';
import { Validated } from './validated';
import styles from './style.module.css';

const { MediaEditControl } = unlock( mediaUtilsPrivateApis );

const getIds = ( value: unknown ): number[] =>
	( Array.isArray( value ) ? value : [ value ] ).filter( Boolean );

// A file as large as a thumbnail is enough for the preview.
const getPreviewUrl = ( attachment: Attachment< 'view' > ) =>
	attachment.media_details?.sizes?.medium_large?.source_url ??
	attachment.media_details?.sizes?.medium?.source_url ??
	attachment.source_url;

/**
 * An image, a gallery, or a file of the media library.
 */
export const media: Control< ConfigOf< 'image' | 'gallery' | 'file' > > = {
	async prepare( config, value ) {
		const { canUser, getEntityRecords } = resolveSelect( coreStore );
		const include = getIds( value ).toSorted( ( a, b ) => a - b );
		// The same requests as in `MediaEditControl`.
		await Promise.all( [
			canUser( 'create', { kind: 'postType', name: 'attachment' } ),
			include.length &&
				getEntityRecords( 'postType', 'attachment', { include } ),
		] );
	},
	Edit( { config, field, validity, markWhenOptional, ...props } ) {
		const isFile = config.control === 'file';
		return (
			<Validated
				field={ field }
				validity={ validity }
				markWhenOptional={ markWhenOptional }
				hasValue={
					getIds( field.getValue( { item: props.data } ) ).length > 0
				}
			>
				{ ( label ) => (
					<div
						className={
							config.control === 'image'
								? styles.image
								: undefined
						}
					>
						<MediaEditControl
							{ ...props }
							field={ { ...field, label } }
							allowedTypes={
								config.allowedTypes ?? [
									isFile ? '*' : 'image',
								]
							}
							multiple={ config.control === 'gallery' }
							isExpanded={ ! isFile }
							getPreviewUrl={ getPreviewUrl }
						/>
					</div>
				) }
			</Validated>
		);
	},
	render: function Attachments( { config, item, field } ) {
		const value = field.getValue( { item } );
		const attachments = useSelect(
			( select ) => {
				const include = getIds( value );
				return include.length > 0
					? ( select( coreStore ).getEntityRecords(
							'postType',
							'attachment',
							{
								include,
								orderby: 'include',
								per_page: include.length,
							}
						) as Attachment< 'view' >[] | null )
					: null;
			},
			[ value ]
		);
		if ( ! attachments ) {
			return null;
		}
		if ( config.control === 'file' ) {
			return decodeEntities( attachments[ 0 ]?.title.rendered ?? '' );
		}
		return (
			<span className={ styles.thumbnails }>
				{ attachments.map( ( attachment ) => (
					<img
						key={ attachment.id }
						className={ styles.thumbnail }
						src={
							attachment.media_details?.sizes?.thumbnail
								?.source_url ?? attachment.source_url
						}
						alt={ attachment.alt_text }
					/>
				) ) }
			</span>
		);
	},
};
