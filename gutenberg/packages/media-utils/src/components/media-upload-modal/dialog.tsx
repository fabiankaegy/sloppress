import clsx from 'clsx';
import {
	Button as WCButton,
	DropZone,
	FormFileUpload,
	Modal,
} from '@wordpress/components';
import {
	privateApis as coreDataPrivateApis,
	store as coreStore,
} from '@wordpress/core-data';
import { resolveSelect, useDispatch } from '@wordpress/data';
import { DataViewsPicker } from '@wordpress/dataviews';
import type { ActionButton, Field, View } from '@wordpress/dataviews';
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { upload as uploadIcon } from '@wordpress/icons';
import { Stack } from '@wordpress/ui';
import type { Attachment, RestAttachment } from '../../utils/types';
import { transformAttachment } from '../../utils/transform-attachment';
import { unlock } from '../../lock-unlock';
import { Details } from './details';
import { addFrameFields, getPreparedFiles } from './frame-fields';
import { PickerContext } from './thumbnail';
import { useInvalidateAttachmentResolutions } from './use-invalidate-attachment-resolutions';
import { getUploadItem, useUploads, type UploadFunction } from './use-uploads';
import { defaultLayouts } from './view';

const { useEntityRecordsWithPermissions } = unlock( coreDataPrivateApis );

/**
 * Keeps the shortcuts for undo and redo from the page behind the dialog. In a field, the
 * browser still does what they say.
 *
 * @param event The key.
 */
function keepUndo( event: React.KeyboardEvent ) {
	if (
		( event.metaKey || event.ctrlKey ) &&
		[ 'z', 'y' ].includes( event.key.toLowerCase() )
	) {
		event.stopPropagation();
	}
}

const dataViewsConfig = {
	// Repeats `DataViewsPicker`'s own default, which passing `config` at all
	// would otherwise replace.
	perPageSizes: [ 10, 20, 50, 100 ],
	// Seeing whether a media item is portrait or landscape before inserting
	// it matters here, so offer the crop/fit switch in the view options.
	mediaFitControl: true,
};

const getItemId = ( { id }: RestAttachment ) => String( id );

const getTitle = ( { title }: RestAttachment ) =>
	title.raw || title.rendered || __( '(no title)' );

/**
 * Returns the types that can be chosen in the way that a file input reads them.
 *
 * @param allowedTypes The types, such as `image` or `image/png`.
 */
const getAccept = ( allowedTypes?: string[] ) =>
	! allowedTypes || allowedTypes.includes( '*' )
		? undefined
		: allowedTypes
				.map( ( type ) =>
					/[/.]/.test( type ) ? type : `${ type }/*`
				)
				.join( ',' );

interface PaginationInfo {
	totalItems: number;
	totalPages: number;
}

type Values = Record< string, Partial< RestAttachment > >;

/**
 * Returns the file as blocks expect it, with what someone has just written about it.
 *
 * @param uploaded The file, when it was uploaded here.
 * @param record   The file, when the list had it.
 * @param values   What someone has written.
 */
function getAttachment(
	uploaded: Attachment | undefined,
	record: RestAttachment | undefined,
	values: Partial< RestAttachment > = {}
): Attachment | undefined {
	if ( uploaded ) {
		const { alt_text: alt = uploaded.alt, caption } = values;
		return {
			...uploaded,
			alt,
			caption: ( caption as unknown as string ) ?? uploaded.caption,
		} as Attachment;
	}
	const { caption, ...others } = values;
	return (
		record &&
		transformAttachment( {
			...record,
			...others,
			...( caption !== undefined && {
				caption: {
					...record.caption,
					raw: caption as unknown as string,
				},
			} ),
		} )
	);
}

/**
 * The dialog of the media library. It only exists while it is open, so it always starts
 * with the files that are chosen now.
 *
 * @param props
 * @param props.title          Its title.
 * @param props.buttonLabel    What its button says that it does.
 * @param props.className      A class for it.
 * @param props.isDismissible  Whether it has a button to close it.
 * @param props.allowedTypes   The types that can be chosen.
 * @param props.multiple       Whether several files can be chosen.
 * @param props.value          The files that are chosen now.
 * @param props.search         Whether it has a search.
 * @param props.searchLabel    The label of the search.
 * @param props.records        The files on the current page of the list.
 * @param props.fields         What the list can show.
 * @param props.view           The view of the list.
 * @param props.onChangeView   Changes the view.
 * @param props.onReset        Resets the view. False when there is nothing to reset.
 * @param props.isLoading      Whether the files are loading.
 * @param props.paginationInfo How many files and pages there are.
 * @param props.onUpload       Uploads files.
 * @param props.onSelect       Gets the chosen files.
 * @param props.onClose        Closes the dialog.
 */
export function PickerDialog( {
	title,
	buttonLabel,
	className,
	isDismissible,
	allowedTypes,
	multiple,
	value,
	search,
	searchLabel,
	records,
	fields,
	view,
	onChangeView,
	onReset,
	isLoading,
	paginationInfo,
	onUpload,
	onSelect,
	onClose,
}: {
	title: string;
	buttonLabel: string;
	className?: string;
	isDismissible: boolean;
	allowedTypes?: string[];
	multiple: boolean;
	value?: number | number[];
	search: boolean;
	searchLabel: string;
	records: RestAttachment[];
	fields: Field< RestAttachment >[];
	view: View;
	onChangeView: ( view: View ) => void;
	onReset: ( () => void ) | false;
	isLoading: boolean;
	paginationInfo: PaginationInfo;
	onUpload: UploadFunction;
	onSelect: ( media: Attachment | Attachment[] ) => void;
	onClose?: () => void;
} ) {
	const { saveEntityRecord } = useDispatch( coreStore );
	const invalidateAttachmentResolutions =
		useInvalidateAttachmentResolutions();

	const [ initialIds ] = useState( () =>
		[ value ?? [] ].flat().filter( Boolean )
	);
	const { records: initialRecords, isResolving: isLoadingInitial } =
		useEntityRecordsWithPermissions(
			'postType',
			'attachment',
			{
				include: initialIds,
				per_page: 100,
				status: 'inherit',
				media_picker: true,
			},
			{ enabled: initialIds.length > 0 }
		) as { records: RestAttachment[] | null; isResolving: boolean };
	const [ selection, setSelection ] = useState( () =>
		initialIds.map( String )
	);
	/** The file whose details show. */
	const [ activeId, setActiveId ] = useState(
		() => selection.at( -1 ) ?? ''
	);
	/** The chosen files, which can be from several pages. */
	const [ chosen, setChosen ] = useState< Record< string, RestAttachment > >(
		{}
	);
	const { uploads, add, retry, remove, waitFor } = useUploads(
		onUpload,
		allowedTypes
	);

	const isFirstPage = ! view.search && ( view.page ?? 1 ) === 1;
	const isEveryFile = isFirstPage && ! view.filters?.length;
	const items = useMemo( () => {
		const uploadedIds = uploads.map( ( { attachment } ) => attachment?.id );
		const listed = records.filter(
			( { id } ) => ! uploadedIds.includes( id )
		);
		const isListed = ( id: number ) =>
			uploadedIds.includes( id ) ||
			listed.some( ( item ) => item.id === id );
		return [
			// Where the server lists them later.
			...( isFirstPage ? uploads.map( getUploadItem ) : [] ),
			// The current image can be on another page. A gallery keeps its order.
			...( isEveryFile
				? initialIds.flatMap(
						( id ) =>
							( ! isListed( id ) &&
								initialRecords?.find(
									( item ) => item.id === id
								) ) ||
							[]
					)
				: [] ),
			...listed,
		];
	}, [
		uploads,
		records,
		isFirstPage,
		isEveryFile,
		initialIds,
		initialRecords,
	] );

	const findRecord = ( id: string ) =>
		items.find( ( item ) => getItemId( item ) === id ) ??
		chosen[ id ] ??
		initialRecords?.find( ( item ) => getItemId( item ) === id );

	const changeSelection = ( ids: string[] ) => {
		setSelection( ids );
		setActiveId(
			ids.findLast( ( id ) => ! selection.includes( id ) ) ??
				ids.at( -1 ) ??
				''
		);
		setChosen(
			Object.fromEntries(
				ids.flatMap( ( id ) => {
					const record = findRecord( id );
					return record ? [ [ id, record ] ] : [];
				} )
			)
		);
	};

	const addFiles = ( files: File[] ) => {
		if ( files.length ) {
			const ids = add( files );
			changeSelection(
				multiple ? [ ...selection, ...ids ] : ids.slice( 0, 1 )
			);
		}
	};

	/** What someone has written. */
	const [ values, setValues ] = useState< Values >( {} );
	const [ unsavedIds, setUnsavedIds ] = useState< string[] >( [] );
	const savedRef = useRef< Values >( {} );
	const save = ( current = uploads ) => {
		for ( const [ id, changed ] of Object.entries( values ) ) {
			const upload = current.find( ( item ) => item.id === id );
			const attachmentId = upload ? upload.attachment?.id : Number( id );
			if ( ! attachmentId || savedRef.current[ id ] === changed ) {
				continue;
			}
			savedRef.current[ id ] = changed;
			setUnsavedIds( ( ids ) => ids.filter( ( item ) => item !== id ) );
			saveEntityRecord(
				'postType',
				'attachment',
				{ id: attachmentId, ...changed },
				{ throwOnError: true }
			).catch( () => {
				delete savedRef.current[ id ];
				setUnsavedIds( ( ids ) => [ ...ids, id ] );
			} );
		}
	};
	useEffect( () => {
		// Someone can have written about a file before the server had it.
		save();
		// eslint-disable-next-line react-hooks/exhaustive-deps -- Leaving a field saves the rest.
	}, [ uploads ] );

	const leave = ( current = uploads ) => {
		save( current );
		if ( current.some( ( { attachment } ) => attachment ) ) {
			// Every page of the list is another one now.
			invalidateAttachmentResolutions();
		}
	};

	const [ isInserting, setIsInserting ] = useState( false );
	const insert = async ( ids: string[] ) => {
		if ( ! ids.length || isInserting ) {
			return;
		}
		setIsInserting( true );
		const done = await waitFor( ids );
		if ( done.some( ( { error } ) => error ) ) {
			// Its card and the details say why.
			setIsInserting( false );
			return;
		}
		const unknown = ids.filter(
			( id ) =>
				! findRecord( id ) && ! done.some( ( item ) => item.id === id )
		);
		const others = unknown.length
			? await resolveSelect(
					coreStore
				).getEntityRecords< RestAttachment >(
					'postType',
					'attachment',
					{
						include: unknown,
						per_page: -1,
						media_picker: true,
					}
				)
			: [];
		const attachments = ids.flatMap( ( id ) => {
			const attachment = getAttachment(
				done.find( ( item ) => item.id === id )?.attachment,
				findRecord( id ) ??
					others?.find( ( item ) => getItemId( item ) === id ),
				values[ id ]
			);
			return attachment ? { id, attachment } : [];
		} );
		const prepared = await getPreparedFiles(
			attachments.map( ( { attachment } ) => attachment.id )
		);
		const files = attachments.map( ( { id, attachment } ) => {
			const { alt, caption } = attachment;
			return {
				...addFrameFields( attachment ),
				...prepared.get( attachment.id ),
				// The server might not have what someone just wrote.
				...( values[ id ]?.alt_text !== undefined && { alt } ),
				...( values[ id ]?.caption !== undefined && { caption } ),
			};
		} );
		setIsInserting( false );
		if ( files.length ) {
			leave( done );
			onSelect( multiple ? files : files[ 0 ] );
		}
	};

	const actions: ActionButton< RestAttachment >[] = [
		{
			id: 'select',
			label: buttonLabel,
			isPrimary: true,
			supportsBulk: multiple,
			callback: () => insert( selection ),
		},
	];

	const isReady = ! isLoading && ! isLoadingInitial;
	const listRef = useRef< HTMLDivElement >( null );
	// The name of a card says its place, like the number on it.
	const namedFields = useMemo(
		() =>
			! multiple
				? fields
				: fields.map( ( field ) =>
						field.id !== 'title'
							? field
							: {
									...field,
									getValue: ( {
										item,
									}: {
										item: RestAttachment;
									} ) => {
										const place = selection.indexOf(
											getItemId( item )
										);
										const name = getTitle( item );
										return place < 0
											? name
											: sprintf(
													/* translators: 1: Name of a file. 2: Its place among the chosen files. 3: Number of chosen files. */
													__(
														'%1$s, %2$d of %3$d selected'
													),
													name,
													place + 1,
													selection.length
												);
									},
									render: ( {
										item,
									}: {
										item: RestAttachment;
									} ) => <>{ getTitle( item ) }</>,
								}
					),
		[ fields, multiple, selection ]
	);

	const activeItem = findRecord( activeId );
	const activeIndex = items.findIndex(
		( item ) => getItemId( item ) === activeId
	);
	// The current image is in view, and the details never cover the one that was chosen.
	useEffect( () => {
		listRef.current
			?.querySelectorAll( '[role="option"]' )
			[ activeIndex ]?.scrollIntoView( { block: 'nearest' } );
	}, [ activeIndex, isReady ] );
	return (
		<Modal
			title={ title }
			onRequestClose={ () => {
				leave();
				onClose?.();
			} }
			onKeyDown={ keepUndo }
			isDismissible={ isDismissible }
			className={ className }
			overlayClassName="media-upload-modal"
			size="fill"
			headerActions={
				<FormFileUpload
					accept={ getAccept( allowedTypes ) }
					multiple
					onChange={ ( event ) =>
						addFiles( Array.from( event.target.files ?? [] ) )
					}
					render={ ( { openFileDialog } ) => (
						<WCButton
							onClick={ openFileDialog }
							icon={ uploadIcon }
							variant="secondary"
							size="compact"
						>
							{ __( 'Add media' ) }
						</WCButton>
					) }
				/>
			}
		>
			<DropZone
				// The card of a file with another type says that it is not allowed.
				onFilesDrop={ addFiles }
				label={ __( 'Drop files to upload' ) }
			/>
			<PickerContext.Provider
				value={ { uploads, order: multiple ? selection : undefined } }
			>
				<DataViewsPicker
					data={ items }
					fields={ namedFields }
					view={ view }
					onChangeView={ onChangeView }
					actions={ actions }
					selection={ selection }
					onChangeSelection={ changeSelection }
					onConfirmItem={ ( id ) =>
						insert(
							multiple
								? [ ...new Set( [ ...selection, id ] ) ]
								: [ id ]
						)
					}
					isLoading={ ! isReady }
					paginationInfo={ paginationInfo }
					defaultLayouts={ defaultLayouts }
					config={ dataViewsConfig }
					getItemId={ getItemId }
					itemListLabel={ __( 'Media items' ) }
					onReset={ onReset }
				>
					<div className="media-upload-modal__columns">
						<div
							className="media-upload-modal__list"
							ref={ listRef }
						>
							<Stack
								direction="row"
								align="top"
								justify="space-between"
								className="dataviews__view-actions"
								gap="xs"
							>
								<Stack
									direction="row"
									gap="sm"
									justify="start"
									className="dataviews__search"
								>
									{ search && (
										<DataViewsPicker.Search
											label={ searchLabel }
										/>
									) }
								</Stack>
								<Stack
									direction="row"
									gap="xs"
									style={ { flexShrink: 0 } }
								>
									<DataViewsPicker.LayoutSwitcher />
									<DataViewsPicker.ViewConfig />
								</Stack>
							</Stack>
							<DataViewsPicker.FiltersToggled className="dataviews-filters__container" />
							<DataViewsPicker.Layout />
						</div>
						<section
							className={ clsx( 'media-upload-modal__details', {
								'is-empty': ! activeItem,
							} ) }
							aria-label={ __( 'Details' ) }
						>
							<Details
								key={ activeId }
								position={
									multiple && selection.length > 1
										? selection.indexOf( activeId ) + 1
										: undefined
								}
								count={ selection.length }
								isUnsaved={ unsavedIds.includes( activeId ) }
								onSave={ () => save() }
								item={
									activeItem && {
										...activeItem,
										...values[ activeId ],
									}
								}
								upload={ uploads.find(
									( { id } ) => id === activeId
								) }
								onChange={ ( changed ) =>
									setValues( {
										...values,
										[ activeId ]: {
											...values[ activeId ],
											...changed,
										},
									} )
								}
								onRetry={ () => retry( activeId ) }
								onRemove={ () => {
									remove( activeId );
									changeSelection(
										selection.filter(
											( id ) => id !== activeId
										)
									);
								} }
							/>
						</section>
					</div>
					<DataViewsPicker.Footer />
				</DataViewsPicker>
			</PickerContext.Provider>
		</Modal>
	);
}
