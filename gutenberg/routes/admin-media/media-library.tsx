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
import type { FileData, Library } from './types';
import { UploadList } from './upload-list';
import { useFileChanges } from './use-file-changes';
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
 * The media library, as a grid or as a table. The server renders both of them from the
 * table that the classic file prints.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.media  What only the library has.
 * @param props.list   The list.
 */
export function MediaLibrary( {
	screen,
	media,
	list: serverList,
}: {
	screen: Screen;
	media: Library;
	list: List;
} ) {
	const admin = useAdminScreen(
		useMemo( () => {
			const count = serverList.rows.length;
			return {
				...screen,
				description: count
					? {
							text: sprintf(
								/* translators: 1: Number of files on the page, 2: Number of all files. */
								_n(
									'Showing %1$d of %2$d file',
									'Showing %1$d of %2$d files',
									serverList.totalItems
								),
								count,
								serverList.totalItems
							),
							link: null,
						}
					: null,
			};
		}, [ screen, serverList ] )
	);
	const { submit, showMessage } = admin;
	const { change, saveNow, status, getFile } = useFileChanges( showMessage );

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
		const { item: _item, ...args } = serverList.args;
		return {
			...serverList,
			// Another page or view does not have the open file.
			args,
			rows: serverList.rows
				.filter( ( { id } ) => ! hiddenIds.includes( id ) )
				.map( ( row ) => {
					const file = getFile( row.file! );
					return file === row.file
						? row
						: {
								...row,
								file,
								title: file.title || __( '(no title)' ),
							};
				} ),
		};
	}, [ serverList, hiddenIds, getFile ] );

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
		const { fields: columns, layout } = getView( serverList );
		return {
			grid: GRID,
			table: { mediaField: 'image', fields: columns, layout },
		};
	}, [ serverList ] );
	const prepareView = ( view: ViewTable ) =>
		media.mode === 'grid'
			? { ...view, ...GRID, type: 'grid' as const }
			: { ...view, mediaField: 'image' };

	// The file can be on another page of the list.
	const [ openFile, setOpenFile ] = useState< FileData | null >( media.item );
	const [ lastScreen, setLastScreen ] = useState( screen );
	if ( screen !== lastScreen ) {
		setLastScreen( screen );
		setOpenFile( media.item );
	}
	const file =
		openFile && ! hiddenIds.includes( openFile.id )
			? getFile( openFile )
			: null;

	const [ hasDetails, setHasDetails ] = useState( media.hasDetails );
	const showDetails = ( isShown: boolean, id?: string ) => {
		void saveNow();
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
	const open = ( next: FileData ) => {
		setOpenFile( next );
		showDetails( true, next.id );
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
				onOpen={ ( item ) => open( item.file! ) }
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
							onMessage={ showMessage }
						/>
					</>
				}
			>
				{ media.upload && <DropZone onFilesDrop={ upload } /> }
				<DetailsPanel
					file={ file }
					item={ list.rows.find( ( { id } ) => id === file?.id ) }
					actions={ actions }
					status={ status }
					hasFields={ media.hasFields }
					isOpen={ hasDetails }
					onChange={ ( values ) => change( file!, values ) }
					onMessage={ showMessage }
					onBack={ () => {
						setOpenFile( null );
						showDetails( true );
					} }
					onClose={ () => showDetails( false ) }
				/>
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
