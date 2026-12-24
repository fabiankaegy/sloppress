'use client';

import { DropZone } from '@wordpress/components';
import type {
	DataViewRenderFieldProps,
	Field,
	SupportedLayouts,
	ViewTable,
} from '@wordpress/dataviews';
import {
	createContext,
	useCallback,
	useContext,
	useEffect,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { drawerRight, upload as uploadIcon } from '@wordpress/icons';
import {
	focusRow,
	invalidateScreens,
	postAjaxJson,
	replaceAddress,
	useAdminScreen,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import { getBulkRequest } from '../admin-screen/list-actions';
import {
	getFields,
	ListContent,
	TitleCell,
	useChangedList,
} from '../admin-screen/list-screen';
import { getView } from '../admin-screen/list-view';
import type { List, Row, Screen } from '../admin-screen/types';
import { ConfirmDialog } from '../admin-screen/confirm-dialog';
import { DetailsPanel } from './details-panel';
import { useFileInput } from './file-input';
import { useMediaActions } from './media-actions';
import { ImageEditorDialog } from './image-editor-dialog';
import { LibraryThumbnail, OpenFile } from './thumbnail';
import type { FileData, Library } from './types';
import { UploadCard } from './upload-card';
import { addUploads } from './upload-rows';
import { UploadTitle } from './upload-title';
import { useFileChanges, type FileChange } from './use-file-changes';
import { useUploads, type Upload } from './use-uploads';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../../packages/media-fields/build-style/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/** The files are the content, so there is nothing else in the grid. */
const GRID = {
	mediaField: 'image',
	showTitle: false,
	fields: [],
	// Pictures keep their shape, as in the media picker of the editor.
	layout: {
		previewSize: 120,
		density: 'compact' as const,
		mediaFit: 'contain' as const,
	},
};

/** What the cells of an upload need. */
const UploadsContext = createContext< {
	isGrid: boolean;
	onRetry: ( upload: Upload ) => void;
	onDismiss: ( upload: Upload ) => void;
} >( { isGrid: false, onRetry: () => {}, onDismiss: () => {} } );

// Not inside of the fields, or all images are replaced after each change.
function ImageCell( { item }: { item: Row } ) {
	const { isGrid, onRetry, onDismiss } = useContext( UploadsContext );
	return (
		<>
			<LibraryThumbnail file={ item.file! } />
			{ item.upload && isGrid && ! item.upload.attachment && (
				<UploadCard
					upload={ item.upload }
					onRetry={ onRetry }
					onDismiss={ onDismiss }
				/>
			) }
		</>
	);
}

function FileTitleCell( props: DataViewRenderFieldProps< Row > ) {
	const { onRetry, onDismiss } = useContext( UploadsContext );
	return props.item.upload ? (
		<UploadTitle
			upload={ props.item.upload }
			onRetry={ onRetry }
			onDismiss={ onDismiss }
		/>
	) : (
		<TitleCell { ...props } />
	);
}

/**
 * Sets the file in the URL, which is the same as in the classic grid.
 *
 * @param id        The ID of the file, if any.
 * @param isEditing Whether the image editor is open.
 */
function setItem( id?: string, isEditing = false ) {
	const url = new URL( window.location.href );
	if ( id ) {
		url.searchParams.set( 'item', id );
	} else {
		url.searchParams.delete( 'item' );
	}
	if ( isEditing ) {
		url.searchParams.set( 'mode', 'edit' );
	} else {
		url.searchParams.delete( 'mode' );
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
	const list = useMemo( (): List => {
		const { item: _item, mode: _mode, ...args } = state.list!.args;
		// Another page or view does not have the open file.
		return { ...state.list!, args, perPages: media.perPages };
	}, [ state.list, media.perPages ] );
	const changedList = useChangedList( screen, list, submit );
	const { rows } = changedList;
	const { uploads, upload, retry, dismiss, forgetListed } = useUploads(
		media.upload,
		( attachments ) => {
			if ( attachments.length === 1 ) {
				setItem( String( attachments[ 0 ].id ) );
			}
			return submit( async ( send ) => {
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
	const dismissAndFocus = useCallback(
		( item: Upload ) => {
			dismiss( item );
			window.requestAnimationFrame( () => focusRow( 0 ) );
		},
		[ dismiss ]
	);
	const listKey = JSON.stringify( list.args );
	const [ lastListKey, setLastListKey ] = useState( listKey );
	if ( listKey !== lastListKey ) {
		// Another page or order has its own places for them.
		setLastListKey( listKey );
		forgetListed();
	}
	const shownList = useMemo(
		() => ( {
			...changedList,
			rows: addUploads( changedList.rows, uploads ),
		} ),
		[ changedList, uploads ]
	);

	const isGrid = media.mode === 'grid';
	const actions = useMediaActions(
		changedList,
		admin,
		media.findNonce,
		setItem
	);
	const fields = useMemo(
		() =>
			getFields( list ).map( ( field ): Field< Row > => {
				if ( field.id === 'image' ) {
					return { ...field, render: ImageCell };
				}
				if ( field.id === list.titleField ) {
					return { ...field, render: FileTitleCell };
				}
				return field;
			} ),
		[ list ]
	);
	const uploadsContext = useMemo(
		() => ( { isGrid, onRetry: retry, onDismiss: dismissAndFocus } ),
		[ isGrid, retry, dismissAndFocus ]
	);
	const layouts = useMemo( (): SupportedLayouts => {
		const { fields: columns, layout } = getView( screen.list! );
		return {
			grid: GRID,
			table: { mediaField: 'image', fields: columns, layout },
		};
	}, [ screen ] );
	const prepareView = ( view: ViewTable ) =>
		isGrid
			? { ...view, ...GRID, type: 'grid' as const }
			: { ...view, mediaField: 'image' };

	const [ openId, setOpenId ] = useState( media.item?.id );
	const [ loadedFiles, setLoadedFiles ] = useState<
		Record< string, FileData >
	>( {} );
	const [ lastScreen, setLastScreen ] = useState( screen );
	if ( screen !== lastScreen ) {
		setLastScreen( screen );
		setOpenId( media.item?.id );
		setLoadedFiles( {} );
	}
	const openItem = rows.find( ( { id } ) => id === openId );
	const { item } = state.media as Library;
	const rowFile = openItem?.file ?? null;
	const hasRowDetails = rowFile !== null && rowFile.nonce !== undefined;
	const loadedFile = openId ? loadedFiles[ openId ] : undefined;
	let file: FileData | null = null;
	if ( rowFile ) {
		if ( hasRowDetails ) {
			file = rowFile;
		} else if ( loadedFile ) {
			file = { ...loadedFile, ...rowFile };
		} else if ( item && item.id === openId ) {
			file = { ...item, ...rowFile };
		} else {
			file = rowFile;
		}
	} else if (
		item &&
		item.id === openId &&
		// Otherwise, the server is still removing it.
		! list.rows.some( ( { id } ) => id === openId )
	) {
		// It is on another page of the list.
		file = item;
	}

	// They show for an open file, and always for someone who opened them without one.
	const [ keepsDetails, setKeepsDetails ] = useState( media.hasDetails );
	const [ isClosed, setIsClosed ] = useState( false );
	const hasDetails = ! isClosed && ( keepsDetails || !! file );
	const needsDetails =
		hasDetails &&
		!! openId &&
		!! openItem &&
		! openItem.upload &&
		!! file &&
		file.nonce === undefined;

	useEffect( () => {
		if ( ! needsDetails || ! openId ) {
			return undefined;
		}
		let isCurrent = true;
		void postAjaxJson< FileData >( {
			action: 'admin-app-get-file',
			id: openId,
		} )
			.then( ( data ) => {
				if ( isCurrent ) {
					setLoadedFiles( ( prev ) => ( {
						...prev,
						[ openId ]: data,
					} ) );
				}
			} )
			.catch( () => {} );
		return () => {
			isCurrent = false;
		};
	}, [ needsDetails, openId ] );
	const showDetails = ( isShown: boolean, id?: string ) => {
		saveNow();
		setItem( isShown ? id : undefined );
		setIsClosed( ! isShown );
		const isKept = isShown && ( keepsDetails || ! id );
		if ( isKept !== keepsDetails ) {
			setKeepsDetails( isKept );
			// WordPress remembers it, so the screens from before are outdated.
			( window as any ).setUserSetting?.(
				'mediadetails',
				isKept ? 'show' : 'hide'
			);
			invalidateScreens();
		}
	};
	const open = ( id: string ) => {
		setOpenId( id );
		showDetails( true, id );
	};

	// Not on the server, because a dialog needs the page.
	const [ isEditing, setIsEditing ] = useState( false );
	useEffect( () => {
		setIsEditing( screen.args.mode === 'edit' );
	}, [ screen ] );
	const editImage = ( isOpen: boolean ) => {
		saveNow();
		setIsEditing( isOpen );
		setItem( file?.id, isOpen );
	};
	const showImage = async ( message: string ) => {
		if ( file?.id ) {
			const id = file.id;
			setLoadedFiles( ( prev ) => {
				const { [ id ]: _removed, ...rest } = prev;
				return rest;
			} );
		}
		setItem( file?.id );
		await submit( async ( send ) => {
			await send( window.location.href );
			showMessage( message );
		} );
		setIsEditing( false );
	};

	const { openFiles, fileInput } = useFileInput( upload );

	const [ isEmptying, setIsEmptying ] = useState( false );
	const headerActions: HeaderAction[] = [];
	if ( media.emptyTrash && list.form ) {
		headerActions.push( {
			id: 'empty-trash',
			label: __( 'Empty trash' ),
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
			<UploadsContext.Provider value={ uploadsContext }>
				<ListContent
					admin={ admin }
					changedList={ shownList }
					actions={ actions }
					fields={ fields }
					layouts={ layouts }
					prepareView={ prepareView }
					headerActions={ headerActions }
					onOpen={ ( { id } ) => open( id ) }
					before={ fileInput }
					hasDetails={ hasDetails }
					panels={
						<DetailsPanel
							file={ file }
							item={ openItem }
							actions={ actions }
							status={ status }
							hasFields={ media.hasFields }
							isOpen={ hasDetails }
							onEditImage={ () => editImage( true ) }
							onChange={ ( values ) => change( file!, values ) }
							onChangeFields={ admin.change }
							onClose={ () => showDetails( false ) }
						/>
					}
				>
					{ media.upload && <DropZone onFilesDrop={ upload } /> }
					{ isEditing && file?.imageEditor && (
						<ImageEditorDialog
							key={ file.id }
							file={ file }
							onClose={ () => editImage( false ) }
							onSave={ showImage }
							onError={ showMessage }
						/>
					) }
					{ isEmptying && (
						<ConfirmDialog
							title={ __( 'Empty trash' ) }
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
			</UploadsContext.Provider>
		</OpenFile.Provider>
	);
}
