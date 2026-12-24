import { Button as WCButton } from '@wordpress/components';
import { useCopyToClipboard, useDebounce } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useDispatch, useRegistry } from '@wordpress/data';
import { DataForm } from '@wordpress/dataviews';
import { useCallback, useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { copy, download, external, pencil } from '@wordpress/icons';
import type { Media } from '@wordpress/media-editor';
import { store as noticesStore } from '@wordpress/notices';
import { Spinner, Stack } from '@wordpress/ui';
import { useRun } from '../admin-screen/actions';
import type { AdminScreen } from '../admin-screen/types';
import { CompatFields } from './compat-fields';
import { SidePanel } from './side-panel';
import styles from './style.module.css';
import type { MediaData } from './types';
import { getTitle, useAttachment } from './use-attachment';

const ENTITY = [ 'postType', 'attachment' ] as const;

/** How long after the last change it gets saved, in milliseconds. */
const SAVE_DELAY = 800;

/**
 * Saves the changes of a file by itself: a moment after the last one, and when the
 * panel closes or shows another file.
 *
 * @param id     The ID of the attachment.
 * @param onSave Called after each time.
 * @return The function to call after a change.
 */
function useAutosave( id: number, onSave: () => void ) {
	const registry = useRegistry();
	const { saveEditedEntityRecord } = useDispatch( coreStore );
	const { run } = useRun();
	const save = () => {
		if (
			registry
				.select( coreStore )
				.hasEditsForEntityRecord( ...ENTITY, id )
		) {
			void run( async () => {
				await saveEditedEntityRecord( ...ENTITY, id, {
					throwOnError: true,
				} );
				onSave();
			} );
		}
	};
	const saveRef = useRef( save );
	useEffect( () => {
		saveRef.current = save;
	} );
	useEffect( () => () => saveRef.current(), [] );
	return useDebounce(
		useCallback( () => saveRef.current(), [] ),
		SAVE_DELAY
	);
}

function Preview( { file, media }: { file?: MediaData; media?: Media } ) {
	const [ type ] = media?.mime_type?.split( '/' ) ?? [ file?.type ];
	const url = media?.source_url ?? file?.url;
	if ( type === 'image' ) {
		const { large, full } = media?.media_details?.sizes ?? {};
		// The small image is here already, and the larger one replaces it.
		const src =
			large?.source_url ??
			full?.source_url ??
			( media ? url : file?.image );
		return (
			<div className={ styles.preview }>
				<img src={ src } alt="" />
			</div>
		);
	}
	if ( type === 'video' ) {
		return (
			<div className={ styles.preview }>
				<video
					src={ url }
					poster={ file?.image || undefined }
					controls
				/>
			</div>
		);
	}
	if ( type === 'audio' ) {
		return (
			<div className={ styles.preview }>
				<audio src={ url } controls />
			</div>
		);
	}
	return file?.image ? (
		<div className={ styles.preview }>
			<img src={ file.image } alt="" />
		</div>
	) : null;
}

/**
 * The details of a file, next to the library.
 *
 * @param props
 * @param props.id      The ID of the attachment.
 * @param props.file    What the library knows about it, unless it is on another page.
 * @param props.editUrl The URL of its own screen, when the user can edit it.
 * @param props.screen  The screen.
 * @param props.onClose Called when the user closes it.
 * @param props.onSave  Called after changes are saved.
 */
export function DetailsPanel( {
	id,
	file,
	editUrl,
	screen,
	onClose,
	onSave,
}: {
	id: string;
	file?: MediaData;
	editUrl?: string;
	screen: AdminScreen;
	onClose: () => void;
	onSave: () => void;
} ) {
	const { media, isLoaded, fields, form } = useAttachment( Number( id ) );
	const { editEntityRecord } = useDispatch( coreStore );
	const { createSuccessNotice } = useDispatch( noticesStore );
	const saveLater = useAutosave( Number( id ), onSave );
	const url = media?.source_url ?? file?.url ?? '';
	const copyRef = useCopyToClipboard( url, () => {
		void createSuccessNotice( __( 'File URL copied.' ), {
			type: 'snackbar',
		} );
	} );

	// Someone deleted it, or the URL has a wrong ID.
	const isGone = isLoaded && ! media;
	useEffect( () => {
		if ( isGone ) {
			onClose();
		}
	}, [ isGone, onClose ] );

	return (
		<SidePanel
			title={
				( media && getTitle( media ) ) ||
				file?.filename ||
				__( 'Details' )
			}
			onClose={ onClose }
		>
			<div className={ styles[ 'side-panel-content' ] }>
				<Preview file={ file } media={ media } />
				<Stack direction="row" gap="sm" wrap="wrap">
					{ editUrl && (
						<WCButton
							variant="secondary"
							size="compact"
							icon={ pencil }
							href={ editUrl }
							onClick={ ( event: React.MouseEvent ) =>
								screen.openLink( event.nativeEvent )
							}
						>
							{ file?.type === 'image'
								? __( 'Edit image' )
								: __( 'Edit' ) }
						</WCButton>
					) }
					<WCButton
						variant="secondary"
						size="compact"
						icon={ copy }
						ref={ copyRef }
					>
						{ __( 'Copy URL' ) }
					</WCButton>
					<WCButton
						size="compact"
						icon={ download }
						label={ __( 'Download file' ) }
						href={ url }
						download
					/>
					<WCButton
						size="compact"
						icon={ external }
						label={ __( 'View' ) }
						href={ media?.link ?? url }
						target="_blank"
					/>
				</Stack>
				{ media && form && fields.length ? (
					<DataForm
						data={ media }
						fields={ fields }
						form={ form }
						onChange={ ( edits: Partial< Media > ) => {
							void editEntityRecord(
								...ENTITY,
								Number( id ),
								edits
							);
							saveLater();
						} }
					/>
				) : (
					<Spinner />
				) }
				<CompatFields id={ id } />
			</div>
		</SidePanel>
	);
}
