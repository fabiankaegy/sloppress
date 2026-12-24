'use client';

import { DropZone } from '@wordpress/components';
import type { Field, SupportedLayouts, ViewTable } from '@wordpress/dataviews';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { drawerRight, upload as uploadIcon } from '@wordpress/icons';
import {
	invalidateScreens,
	replaceAddress,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { getBulkRequest } from '../admin-screen/list-actions';
import { getFields, ListContent } from '../admin-screen/list-screen';
import { getView } from '../admin-screen/list-view';
import type { List, Row, Screen } from '../admin-screen/types';
import { ConfirmDialog } from './confirm-dialog';
import { DetailsPanel } from './details-panel';
import { useFileInput } from './file-input';
import { useMediaActions } from './media-actions';
import { LibraryThumbnail, OpenFile } from './thumbnail';
import type { Library } from './types';
import { UploadList } from './upload-list';
import { useFileChanges, type FileChange } from './use-file-changes';
import { useUploads } from './use-uploads';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

/** The files are the content, so there is nothing else in the grid. */
const GRID = {
	mediaField: 'image',
	showTitle: false,
	fields: [],
	layout: { previewSize: 120, density: 'compact' as const },
};

/**
 * Sets the file in the URL, which is the same as in the classic grid.
 *
 * @param id The ID of the file, if any.
 */
function setItem( id?: string ) {
	const url = new URL( window.location.href );
	if ( id ) {
		url.searchParams.set( 'item', id );
	} else {
		url.searchParams.delete( 'item' );
	}
	replaceAddress( url.href );
}

/**
 * Changes a file wherever the screen has it.
 *
 * @param screen        The data of the screen.
 * @param change        The change.
 * @param change.file
 * @param change.values
 */
function reduceFile( screen: Screen, { file, values }: FileChange ): Screen {
	const list = screen.list!;
	const media = screen.media as Library;
	return {
		...screen,
		list: {
			...list,
			rows: list.rows.map( ( row ) =>
				row.id === file.id
					? {
							...row,
							file: { ...row.file!, ...values },
							title:
								( values.title ?? row.file!.title ) ||
								__( '(no title)' ),
						}
					: row
			),
		},
		media: {
			...media,
			item:
				media.item?.id === file.id
					? { ...media.item, ...values }
					: media.item,
		},
	};
}

/**
 * The media library, as a grid or as a table. The server renders both of them from the
 * table that the classic file prints.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.media  What only the library has.
 */
export function MediaLibrary( {
	screen,
	media,
}: {
	screen: Screen;
	media: Library;
} ) {
	const admin = useAdminScreen( screen );
	const { submit, showMessage } = admin;
	const { state, change, saveNow, status } = useFileChanges(
		admin,
		screen,
		reduceFile
	);
	const changedList = state.list!;

	// The files that the server is still removing, until it answers with another list.
	const [ hidden, setHidden ] = useState< {
		screen: Screen;
		ids: string[];
	} >();
	const hide = useCallback(
		( items: Row[] ) => {
			setHidden( { screen, ids: items.map( ( { id } ) => id ) } );
			setItem();
			return () => setHidden( undefined );
		},
		[ screen ]
	);

	const hiddenIds = useMemo(
		() => ( hidden?.screen === screen ? hidden.ids : [] ),
		[ hidden, screen ]
	);

	const list = useMemo( (): List => {
		const { item: _item, ...args } = changedList.args;
		return {
			...changedList,
			// Another page or view does not have the open file.
			args,
			rows: changedList.rows.filter(
				( { id } ) => ! hiddenIds.includes( id )
			),
		};
	}, [ changedList, hiddenIds ] );

	const actions = useMediaActions( list, admin, media.findNonce, hide );
	const fields = useMemo(
		() =>
			getFields( list ).map( ( field ): Field< Row > => {
				if ( field.id === 'image' ) {
					return {
						...field,
						render: ( { item } ) => (
							<LibraryThumbnail file={ item.file! } />
						),
					};
				}
				if ( field.id === 'post_mime_type' ) {
					return {
						...field,
						filterBy: { operators: [ 'is' ], isPrimary: true },
					};
				}
				return field;
			} ),
		[ list ]
	);
	const layouts = useMemo( (): SupportedLayouts => {
		const { fields: columns, layout } = getView( screen.list! );
		return {
			grid: GRID,
			table: { mediaField: 'image', fields: columns, layout },
		};
	}, [ screen ] );
	const prepareView = ( view: ViewTable ) =>
		media.mode === 'grid'
			? { ...view, ...GRID, type: 'grid' as const }
			: { ...view, mediaField: 'image' };

	const [ openId, setOpenId ] = useState( media.item?.id );
	const [ lastScreen, setLastScreen ] = useState( screen );
	if ( screen !== lastScreen ) {
		setLastScreen( screen );
		setOpenId( media.item?.id );
	}
	const openItem = list.rows.find( ( { id } ) => id === openId );
	const { item } = state.media as Library;
	let file = openItem?.file ?? null;
	if (
		! file &&
		item &&
		item.id === openId &&
		! hiddenIds.includes( openId )
	) {
		// It is on another page of the list.
		file = item;
	}

	const [ hasDetails, setHasDetails ] = useState( media.hasDetails );
	const showDetails = ( isShown: boolean, id?: string ) => {
		saveNow();
		setItem( isShown ? id : undefined );
		if ( isShown !== hasDetails ) {
			setHasDetails( isShown );
			// WordPress remembers it, so the screens from before are outdated.
			( window as any ).setUserSetting?.(
				'mediadetails',
				isShown ? 'show' : 'hide'
			);
			invalidateScreens();
		}
	};
	const open = ( id: string ) => {
		setOpenId( id );
		showDetails( true, id );
	};

	const { uploads, upload, retry, dismiss } = useUploads(
		media.upload,
		( attachments ) => {
			if ( attachments.length === 1 ) {
				setItem( String( attachments[ 0 ].id ) );
			}
			void submit( async ( send ) => {
				await send( window.location.href );
				showMessage(
					sprintf(
						/* translators: %d: Number of files. */
						_n(
							'%d file uploaded.',
							'%d files uploaded.',
							attachments.length
						),
						attachments.length
					)
				);
			} );
		}
	);
	const { openFiles, fileInput } = useFileInput( upload );

	const [ isEmptying, setIsEmptying ] = useState( false );
	const headerActions: HeaderAction[] = [];
	if ( media.emptyTrash && list.form ) {
		headerActions.push( {
			id: 'empty-trash',
			label: __( 'Empty Trash' ),
			isPrimary: true,
			onClick: () => setIsEmptying( true ),
		} );
	}
	if ( media.upload ) {
		headerActions.push( {
			id: 'upload',
			label: __( 'Add media' ),
			icon: uploadIcon,
			isPrimary: true,
			variant: 'primary',
			onClick: openFiles,
		} );
	}
	headerActions.push( {
		id: 'details',
		label: hasDetails ? __( 'Hide details' ) : __( 'Show details' ),
		icon: drawerRight,
		isPrimary: true,
		isPressed: hasDetails,
		onClick: () => showDetails( ! hasDetails, file?.id ),
	} );

	return (
		<OpenFile.Provider value={ hasDetails ? file?.id : undefined }>
			<ListContent
				admin={ admin }
				screen={ screen }
				list={ list }
				actions={ actions }
				fields={ fields }
				layouts={ layouts }
				prepareView={ prepareView }
				headerActions={ headerActions }
				onOpen={ ( { id } ) => open( id ) }
				before={
					<>
						{ fileInput }
						<UploadList
							// The others are in the list.
							uploads={ uploads.filter(
								( { attachment } ) => ! attachment
							) }
							onRetry={ retry }
							onDismiss={ dismiss }
						/>
					</>
				}
				panels={
					<DetailsPanel
						file={ file }
						item={ openItem }
						actions={ actions }
						status={ status }
						hasFields={ media.hasFields }
						isOpen={ hasDetails }
						onChange={ ( values ) => change( file!, values ) }
						onChangeFields={ admin.change }
						onClose={ () => showDetails( false ) }
					/>
				}
			>
				{ media.upload && <DropZone onFilesDrop={ upload } /> }
				{ isEmptying && (
					<ConfirmDialog
						title={ __( 'Empty Trash' ) }
						text={ __(
							'All files in the trash will be permanently deleted. Posts that use them will no longer show them. This cannot be undone.'
						) }
						onClose={ () => setIsEmptying( false ) }
						onConfirm={ () => {
							void submit( ( send ) =>
								send(
									...getBulkRequest( list, [], {
										delete_all: '1',
									} )
								)
							);
						} }
					/>
				) }
			</ListContent>
		</OpenFile.Provider>
	);
}
