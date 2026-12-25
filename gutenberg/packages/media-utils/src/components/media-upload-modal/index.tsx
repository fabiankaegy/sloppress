import { useState, useCallback, useMemo, useEffect } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import {
	privateApis as coreDataPrivateApis,
	store as coreStore,
} from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import type { Field, Filter, View } from '@wordpress/dataviews';
import { useView } from '@wordpress/views';
import {
	altTextField,
	attachedToField,
	authorField,
	captionField,
	dateAddedField,
	dateModifiedField,
	descriptionField,
	filenameField,
	filesizeField,
	mediaDimensionsField,
	mediaThumbnailField,
	mimeTypeField,
} from '@wordpress/media-fields';
import type { Attachment, RestAttachment } from '../../utils/types';
import { uploadMedia } from '../../utils/upload-media';
import { unlock } from '../../lock-unlock';
import { PickerDialog } from './dialog';
import { getLabels } from './labels';
import { getTypeElements, toMediaTypes } from './media-types';
import { defaultView } from './view';
import { PickerThumbnail } from './thumbnail';
import { getTaxonomyQueryArgs } from './taxonomy-query';
import type { UploadFunction } from './use-uploads';

const { useEntityRecordsWithPermissions } = unlock( coreDataPrivateApis );

// The one filter the modal keeps out of the persisted view.
const ATTACHED_TO_FIELD = 'attached_to';

type ViewQueryParams = Pick< View, 'page' | 'search' >;

const defaultQueryParams: ViewQueryParams = {
	page: 1,
	search: '',
};

const EMPTY_RECORDS: RestAttachment[] = [];

/**
 * Uploads files outside of an editor. The server makes their sizes, so they are complete at once.
 *
 * @param props           The files, and functions for what happens to them.
 * @param props.onSuccess Gets the files when the server has them.
 */
const uploadToServer: UploadFunction = ( { onSuccess, ...args } ) =>
	uploadMedia( {
		...args,
		onFileChange: ( files ) => {
			// At first, they only have a temporary URL.
			if ( files.every( ( { id } ) => id ) ) {
				onSuccess?.( files );
			}
		},
	} );

interface MediaUploadModalProps {
	/**
	 * Array of allowed media types.
	 */
	allowedTypes?: string[];

	/**
	 * Whether multiple files can be selected.
	 * @default false
	 */
	multiple?: boolean;

	/**
	 * Media item(s) to pre-select — a single ID or an array of IDs. Seeds the
	 * selection each time the modal opens (so an external change is picked up on
	 * the next open); changes while the modal is open are not tracked.
	 */
	value?: number | number[];

	/**
	 * Function called when media is selected.
	 * Receives single attachment object or array of attachments.
	 */
	onSelect: ( media: Attachment | Attachment[] ) => void;

	/**
	 * Function called when the modal is closed without selection.
	 */
	onClose?: () => void;

	/**
	 * Function to handle media uploads.
	 * If not provided, drag and drop will be disabled.
	 */
	onUpload?: UploadFunction;

	/**
	 * Title for the modal. By default, it depends on what the modal is for.
	 */
	title?: string;

	/**
	 * What the button says that it does. By default, it depends on what the
	 * modal is for, such as "Replace image".
	 */
	buttonLabel?: string;

	/**
	 * Whether the files are the images of a gallery.
	 */
	gallery?: boolean;

	/**
	 * Whether the file is the featured image of a post.
	 */
	featuredImageFlow?: boolean;

	/**
	 * Whether the modal is open.
	 */
	isOpen: boolean;

	/**
	 * Whether the modal can be closed by clicking outside or pressing escape.
	 * @default true
	 */
	isDismissible?: boolean;

	/**
	 * Additional CSS class for the modal.
	 */
	modalClass?: string;

	/**
	 * Whether to show a search input.
	 * @default true
	 */
	search?: boolean;

	/**
	 * Label for the search input.
	 */
	searchLabel?: string;

	/**
	 * ID of the post the modal was opened from. When set, the "Attached to"
	 * filter offers an option for media uploaded to that post. Omit outside of
	 * a post context, and for a post media can't be uploaded to.
	 */
	postId?: number;

	/**
	 * Slug of the post type `postId` belongs to. Labels that option with the
	 * post type's own wording — "Uploaded to this page", "Uploaded to this
	 * template" — falling back to a generic label when it is absent.
	 */
	postType?: string;

	/**
	 * Fields registered for attachments, such as a plugin's, shown alongside
	 * the modal's own and available as columns and filters. A field with the
	 * ID of one of the modal's own is left out: those carry behavior specific
	 * to the modal, such as the "Attached to" options for the current post.
	 */
	fields?: Field< RestAttachment >[];
}

/**
 * MediaUploadModal component that uses Modal and DataViewsPicker for media selection.
 *
 * This is a modern functional component alternative to the legacy MediaUpload class component.
 * It provides a cleaner API and better integration with the WordPress block editor.
 *
 * @param props                   Component props
 * @param props.allowedTypes      Array of allowed media types
 * @param props.multiple          Whether multiple files can be selected
 * @param props.value             Currently selected media item(s)
 * @param props.onSelect          Function called when media is selected
 * @param props.onClose           Function called when modal is closed
 * @param props.onUpload          Function to handle media uploads
 * @param props.title             Title for the modal
 * @param props.buttonLabel       What the button says that it does
 * @param props.gallery           Whether the files are the images of a gallery
 * @param props.featuredImageFlow Whether the file is a featured image
 * @param props.isOpen            Whether the modal is open
 * @param props.isDismissible     Whether modal can be dismissed
 * @param props.modalClass        Additional CSS class for modal
 * @param props.search            Whether to show search input
 * @param props.searchLabel       Label for search input
 * @param props.postId            ID of the post the modal was opened from
 * @param props.postType          Slug of that post's type
 * @param props.fields            Fields registered for attachments
 * @return JSX element or null
 */
export function MediaUploadModal( {
	allowedTypes,
	multiple = false,
	value,
	onSelect,
	onClose,
	onUpload,
	title,
	buttonLabel,
	gallery,
	featuredImageFlow,
	isOpen,
	isDismissible = true,
	modalClass,
	search = true,
	searchLabel = __( 'Search media' ),
	postId,
	postType,
	fields: registeredFields,
}: MediaUploadModalProps ) {
	// The "uploaded to this post" option resolves to this ID, and the media query
	// has no use for anything else — a template's entity ID, for instance, is a
	// slug.
	const attachedToPostId = Number.isInteger( postId ) ? postId : undefined;

	// Every post type carries its own wording for this — "Uploaded to this
	// page", "Uploaded to this template" — and core's own media frame labels the
	// same filter with it. Only looked up when the option is on offer, so that a
	// caller passing no post type never triggers the resolver.
	const uploadedToLabel = useSelect(
		( select ) =>
			attachedToPostId && postType
				? select( coreStore ).getPostType( postType )?.labels
						?.uploaded_to_this_item
				: undefined,
		[ attachedToPostId, postType ]
	);

	// The attachment taxonomies, so that a filter on a taxonomy field reaches
	// the query. Only requested when attachments have taxonomies at all.
	const taxonomies = useSelect(
		( select ) => {
			if ( ! isOpen ) {
				return undefined;
			}
			const { getPostType, getTaxonomies } = select( coreStore );
			return getPostType( 'attachment' )?.taxonomies?.length
				? getTaxonomies( { type: 'attachment' } )
				: undefined;
		},
		[ isOpen ]
	);

	const [ queryParams, setQueryParams ] = useState< ViewQueryParams >(
		() => defaultQueryParams
	);

	// Persist view configuration across sessions via the preferences store.
	const {
		view: persistedView,
		updateView,
		isModified,
		resetToDefault,
	} = useView( {
		kind: 'postType',
		name: 'attachment',
		slug: 'media-modal',
		defaultView,
		queryParams,
		onChangeQueryParams: setQueryParams,
	} );

	// The "Attached to" filter is deliberately not persisted. A standing
	// preference like author or mime type is worth carrying between posts, but
	// scoping the library to the post being edited, or to unattached media, is a
	// choice about the task at hand — one that is easy to set, easy to forget,
	// and hides most of the library once it follows the user somewhere else.
	const [ attachedToFilter, setAttachedToFilter ] = useState<
		Filter | undefined
	>();

	const view = useMemo( () => {
		const filters = ( persistedView.filters ?? [] ).filter(
			( { field } ) => field !== ATTACHED_TO_FIELD
		);
		return {
			...persistedView,
			filters: attachedToFilter
				? [ ...filters, attachedToFilter ]
				: filters,
		};
	}, [ persistedView, attachedToFilter ] );

	// Normalize undefined transient DataViews values so they do not persist as modified modal preferences.
	const handleChangeView = useCallback(
		( nextView: View ) => {
			const normalizedView = { ...nextView };
			if ( normalizedView.startPosition === undefined ) {
				delete normalizedView.startPosition;
			}
			setAttachedToFilter(
				normalizedView.filters?.find(
					( { field } ) => field === ATTACHED_TO_FIELD
				)
			);
			updateView( {
				...normalizedView,
				filters: normalizedView.filters?.filter(
					( { field } ) => field !== ATTACHED_TO_FIELD
				),
			} );
		},
		[ updateView ]
	);

	const handleReset = useCallback( () => {
		setAttachedToFilter( undefined );
		resetToDefault();
	}, [ resetToDefault ] );

	// Build query args based on view properties, similar to PostList
	const queryArgs = useMemo( () => {
		const filters: Record< string, any > = {};

		view.filters?.forEach( ( filter ) => {
			// Handle media type filters
			if ( filter.field === 'media_type' ) {
				filters.media_type = toMediaTypes( filter.value );
			}
			// Handle author filters
			if ( filter.field === 'author' ) {
				if ( filter.operator === 'isAny' ) {
					filters.author = filter.value;
				} else if ( filter.operator === 'isNone' ) {
					filters.author_exclude = filter.value;
				}
			}
			// Handle date filters
			if ( filter.field === 'date' || filter.field === 'modified' ) {
				if ( filter.operator === 'before' ) {
					filters.before = filter.value;
				} else if ( filter.operator === 'after' ) {
					filters.after = filter.value;
				}
			}
			// Handle mime type filters
			if ( filter.field === 'mime_type' ) {
				filters.mime_type = filter.value;
			}
			// Handle attachment parent filters. The filter's values name the
			// option the user picked rather than a post ID, so a stored choice
			// can't end up pointing at a post the modal is no longer looking at.
			if (
				filter.field === ATTACHED_TO_FIELD &&
				filter.operator === 'isAny'
			) {
				const parents = (
					Array.isArray( filter.value ) ? filter.value : []
				)
					.map( ( optionValue ) => {
						if ( optionValue === 'unattached' ) {
							return 0;
						}
						return optionValue === 'current'
							? attachedToPostId
							: undefined;
					} )
					.filter( ( parent ) => parent !== undefined );

				// A newly added filter has no value yet, and deselecting every
				// option leaves an empty one: both mean "no constraint".
				if ( parents.length ) {
					filters.parent = parents;
				}
			}
		} );

		// Base media and mime type on allowedTypes if no filter is set
		if (
			! filters.media_type &&
			! filters.mime_type &&
			allowedTypes &&
			! allowedTypes.includes( '*' )
		) {
			const { mediaTypes, mimeTypes } = allowedTypes.reduce(
				( acc, type ) => {
					if ( type.endsWith( '/*' ) ) {
						acc.mediaTypes.push( type.replace( '/*', '' ) );
					} else if ( type.includes( '/' ) ) {
						acc.mimeTypes.push( type );
					} else {
						acc.mediaTypes.push( type );
					}

					return acc;
				},
				{ mediaTypes: [] as string[], mimeTypes: [] as string[] }
			);

			if ( mediaTypes.length ) {
				filters.media_type = mediaTypes;
			}
			if ( mimeTypes.length ) {
				filters.mime_type = mimeTypes;
			}
		}

		return {
			per_page: view.perPage || 20,
			page: view.page || 1,
			status: 'inherit',
			order: view.sort?.direction,
			orderby: view.sort?.field,
			search: view.search,
			_embed: 'author,wp:attached-to',
			// WordPress applies the filters for its media library then.
			media_picker: true,
			...getTaxonomyQueryArgs( view.filters, taxonomies ?? [] ),
			...filters,
		};
	}, [ view, allowedTypes, attachedToPostId, taxonomies ] );

	// Fetch all media attachments using WordPress core data with permissions
	const {
		records: mediaRecords,
		isResolving: isLoading,
		totalItems,
		totalPages,
	} = useEntityRecordsWithPermissions( 'postType', 'attachment', queryArgs, {
		// Every button that can open the dialog has it on the page.
		enabled: isOpen,
	} );

	const typeElements = useMemo(
		() => getTypeElements( allowedTypes ),
		[ allowedTypes ]
	);
	const ownFields: Field< RestAttachment >[] = useMemo(
		() => [
			// Media field definitions from @wordpress/media-fields
			// Cast is safe because RestAttachment has the same properties as Attachment
			{
				...( mediaThumbnailField as Field< RestAttachment > ),
				render: PickerThumbnail,
				enableHiding: false, // Within the modal, the thumbnail should always be shown.
			},
			{
				id: 'title',
				type: 'text' as const,
				label: __( 'Title' ),
				getValue: ( { item }: { item: RestAttachment } ) => {
					const titleValue = item.title.raw || item.title.rendered;
					return titleValue || __( '(no title)' );
				},
			},
			...( typeElements.length > 1
				? [
						{
							id: 'media_type',
							label: __( 'Type' ),
							elements: typeElements,
							filterBy: {
								operators: [ 'isAny' as const ],
								isPrimary: true,
							},
							enableHiding: false,
							enableSorting: false,
						},
					]
				: [] ),
			altTextField as Field< RestAttachment >,
			captionField as Field< RestAttachment >,
			descriptionField as Field< RestAttachment >,
			{
				...( dateAddedField as Field< RestAttachment > ),
				label: __( 'Date' ),
				filterBy: {
					operators: [ 'after', 'before' ],
					// People look for files by when they uploaded them.
					isPrimary: true,
				},
			},
			dateModifiedField as Field< RestAttachment >,
			authorField as Field< RestAttachment >,
			filenameField as Field< RestAttachment >,
			filesizeField as Field< RestAttachment >,
			mediaDimensionsField as Field< RestAttachment >,
			mimeTypeField as Field< RestAttachment >,
			{
				...( attachedToField as Field< RestAttachment > ),
				// The shared field definition is not filterable, because the
				// "Uploaded to this post" option only makes sense with the modal's
				// post context. Values name options, and `queryArgs` above
				// translates them to `parent`.
				elements: [
					...( attachedToPostId
						? [
								{
									value: 'current',
									label:
										uploadedToLabel ??
										__( 'Uploaded to this item' ),
								},
							]
						: [] ),
					{
						value: 'unattached',
						label: _x( 'Unattached', 'media items' ),
					},
				],
				filterBy: { operators: [ 'isAny' ] },
			},
		],
		[ attachedToPostId, uploadedToLabel, typeElements ]
	);

	const fields = useMemo( () => {
		if ( ! registeredFields?.length ) {
			return ownFields;
		}
		const ownIds = new Set( ownFields.map( ( { id } ) => id ) );
		return [
			...ownFields,
			...registeredFields.filter( ( { id } ) => ! ownIds.has( id ) ),
		];
	}, [ ownFields, registeredFields ] );

	// Reset the view (page/search) on close.
	useEffect( () => {
		if ( ! isOpen ) {
			setQueryParams( defaultQueryParams );
		}
	}, [ isOpen ] );

	const paginationInfo = useMemo(
		() => ( {
			totalItems: totalItems ?? 0,
			totalPages,
		} ),
		[ totalItems, totalPages ]
	);

	if ( ! isOpen ) {
		return null;
	}

	return (
		<PickerDialog
			{ ...getLabels( {
				title,
				buttonLabel,
				allowedTypes,
				multiple,
				value,
				gallery,
				featuredImageFlow,
			} ) }
			className={ modalClass }
			isDismissible={ isDismissible }
			allowedTypes={ allowedTypes }
			multiple={ multiple }
			value={ value }
			search={ search }
			searchLabel={ searchLabel }
			records={ mediaRecords ?? EMPTY_RECORDS }
			fields={ fields }
			view={ view }
			onChangeView={ handleChangeView }
			onReset={ isModified || attachedToFilter ? handleReset : false }
			isLoading={ isLoading }
			paginationInfo={ paginationInfo }
			onUpload={ onUpload ?? uploadToServer }
			onSelect={ onSelect }
			onClose={ onClose }
		/>
	);
}
