import { useEvent } from '@wordpress/compose';
import type { Action, Field } from '@wordpress/dataviews';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink } from '@wordpress/ui';
import type { ComponentProps, ComponentType } from 'react';
import {
	AdminPanel,
	AdminScreen,
	getRegisteredBundle,
	inOrder,
	loadBundle,
	refreshScreen,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import {
	focusRow,
	changeList,
	useOptimisticList,
	type ListChange,
	getItemCount,
	AdminList,
} from '@wordpress/routes-admin-app/list';
import { getUserModifications } from '../../packages/views/src/resolve-view';
import { getChangedView, getListUrl, getStatus } from './list-view';
import {
	findPages,
	getAllPosts,
	getFieldElements,
	getHomepageSettings,
	getQuickEdit,
	saveView,
} from './functions';
import { PreviewCanvas } from './preview-canvas';
import { usePostActions } from './post-actions';
import { ConfirmDialog } from '../admin-screen/confirm-dialog';
import {
	getEmptyText,
	getQuestion,
	type Question,
} from '../admin-screen/questions';
import { QuickEditContext } from './quick-edit-context';
import { getTermsFilter } from './terms-filter';
import { usePostChanges } from './use-post-changes';
import { useRegisteredParts } from './registered-parts';
import type {
	HomepageSettingsData,
	Item,
	ListSearch,
	Pagination,
	QuickEditData,
	Screen,
	View,
	ViewOverrides,
} from './types';

const getItemId = ( item: Item ) => String( item.id );
const getItemLevel = ( item: Item ) => item.level;
const canEdit = ( item: Item ) => item.actions.includes( 'edit' );
const getEditUrl = ( item: Item ) =>
	item.editUrl ?? `post.php?post=${ item.id }&action=edit`;

/** What shows below the title on a phone. */
const getPhoneFields = ( { cells, status, states }: Item ) =>
	// Most pages with a mark, such as the homepage, are published.
	( states.length && status === 'publish'
		? [ 'date' ]
		: [ 'status', 'date' ]
	).filter( ( id ) => cells[ id ] );

/** With more posts, an action for all of them would take too long. The server has the same limit. */
const MAX_ITEMS = 5000;

const PARTIAL_ITEM = {
	title: '',
	level: 0,
	states: [],
	link: '',
	revisions: null,
	order: 0,
	rowActions: {},
	record: null,
	editUrl: null,
	cells: {},
	isPartial: true,
};

// Outside of the list, because all links render again with a new one.
const renderItemLink = ( {
	item,
	children,
	...props
}: ComponentProps< 'a' > & { item: Item } ) => (
	<a { ...props } href={ getEditUrl( item ) }>
		{ children }
	</a>
);

/**
 * The posts list.
 *
 * @param props
 * @param props.screen        The data of the screen.
 * @param props.view          The view that the posts are for.
 * @param props.isByRelevance Whether the best matches of the search come first.
 * @param props.items         The posts, as the server has them.
 * @param props.pagination    The number of posts and pages.
 */
export function PostList( {
	screen,
	view: serverView,
	isByRelevance,
	items: serverItems,
	pagination,
}: {
	screen: Screen;
	view: View;
	isByRelevance: boolean;
	items: Item[];
	pagination: Pagination;
} ) {
	const { postType, search, viewList, activeView, layers, labels } = screen;
	const [ selection, setSelection ] = useState< string[] >( [] );
	const admin = useAdminScreen( screen );
	const { navigate, submit, change, showMessage } = admin;
	const [ longChange, setLongChange ] = useState< ListChange< Item > | null >(
		null
	);
	const [ { rows: items, total, counts, isChanged }, showChange ] =
		useOptimisticList(
			useMemo( () => {
				const list = {
					rows: serverItems,
					total: pagination.totalItems,
					counts: Object.fromEntries(
						viewList.map( ( { slug, count } ) => [ slug, count ] )
					),
				};
				return longChange
					? changeList( list, longChange, getItemId )
					: list;
			}, [ serverItems, pagination, viewList, longChange ] ),
			getItemId
		);
	const [ isEmptyingTrash, setIsEmptyingTrash ] = useState( false );
	const [ question, setQuestion ] = useState<
		( Question & { run: () => void } ) | null
	>( null );
	const [ quickEdit, setQuickEdit ] = useState< QuickEditData | null >(
		null
	);
	const [ homepageSettings, setHomepageSettings ] = useState< {
		data: HomepageSettingsData;
		Form: ComponentType< any >;
	} | null >( null );

	// The controls show a change at once, and the posts follow.
	const [ view, setView ] = useState( serverView );
	const [ lastServerView, setLastServerView ] = useState( serverView );
	const [ lastSlug, setLastSlug ] = useState( activeView );
	if ( serverView !== lastServerView ) {
		setLastServerView( serverView );
		setView( serverView );
	}
	if ( activeView !== lastSlug ) {
		setLastSlug( activeView );
		setSelection( [] );
	}

	// The list has a preview of one post next to it, and there is always one.
	const [ isPreviewOpen, setIsPreviewOpen ] = useState( false );
	const hasPreview = view.type === 'list';
	const previewed = hasPreview
		? ( items.findLast( ( item ) =>
				selection.includes( getItemId( item ) )
			) ??
			items.find( ( item ) => getItemId( item ) === search.post ) ??
			items[ 0 ] )
		: undefined;

	const onChangeSelection = ( ids: string[] ) => {
		setSelection( ids );
		if ( hasPreview && ids.length ) {
			setIsPreviewOpen( true );
			replaceAddress(
				getListUrl( {
					...search,
					s: view.search || undefined,
					paged:
						( view.page ?? 1 ) > 1
							? String( view.page )
							: undefined,
					post: ids.at( -1 ),
				} )
			);
		}
	};

	const save = ( changes: ViewOverrides | null ) =>
		change(
			() => saveView( postType, changes ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);

	const onChangeView = ( changed: View ) => {
		const newView = getChangedView( changed, view );
		setView( newView );

		const url = getListUrl( {
			...search,
			s: newView.search || undefined,
			paged:
				( newView.page ?? 1 ) > 1 ? String( newView.page ) : undefined,
			post: undefined,
		} as ListSearch );
		const isNewUrl =
			( newView.page ?? 1 ) !== view.page ||
			( newView.search ?? '' ) !== view.search;
		const changes = getUserModifications( newView, {
			...layers,
			activeViewOverrides: layers.activeViewOverrides ?? undefined,
			persistedView: layers.persistedView ?? undefined,
		} );
		if (
			JSON.stringify( changes ?? null ) ===
			JSON.stringify( layers.persistedView )
		) {
			if ( isNewUrl ) {
				navigate( url, {
					// Typing a search is one step back, not one for each letter.
					replace: newView.search !== view.search,
				} );
			}
			return;
		}
		if ( isNewUrl ) {
			// The answer to the function below is for the address of the page.
			replaceAddress( url );
		}
		save( changes ?? null );
	};

	const plugins = useRegisteredParts< Item >( {
		screen,
		onChange: () => {
			setSelection( [] );
			change( refreshScreen );
		},
		onMessage: showMessage,
	} );

	const hasLockedStatus = !! layers.activeViewOverrides?.filters?.some(
		( { field } ) => field === 'status'
	);
	// The filters ask again for each new list, but their values stay the same.
	const getElements = useMemo( () => {
		const requests = new Map<
			string,
			ReturnType< typeof getFieldElements >
		>();
		return ( id: string ) => {
			const request =
				requests.get( id ) ?? getFieldElements( postType, id );
			requests.set( id, request );
			request.catch( () => requests.delete( id ) );
			return request;
		};
	}, [ postType ] );
	const fields = useMemo(
		() =>
			screen.fields.map(
				( {
					hasElements,
					searchPath,
					registered,
					...field
				} ): Field< Item > => {
					const { id } = field;
					return {
						...field,
						...( hasElements && {
							getElements: () => getElements( id ),
						} ),
						...( searchPath && getTermsFilter( searchPath ) ),
						getValue: ( { item } ) =>
							id === 'title' ? item.title : item.cells[ id ],
						render: ( { item } ) => <>{ item.cells[ id ] }</>,
						...plugins.fields.find( ( part ) => part.id === id ),
						// The tab has one.
						...( id === 'status' &&
							hasLockedStatus && { filterBy: false } ),
					};
				}
			),
		[ screen.fields, plugins.fields, getElements, hasLockedStatus ]
	);

	const { runAction, saveQuickEdit, saveHomepage } = usePostChanges( {
		admin,
		screen,
		items,
		showChange,
		setLongChange,
		shownStatus: getStatus( {
			view: layers.activeViewOverrides ?? undefined,
		} ),
	} );
	/** Returns all posts that match, with only what the actions of core need. */
	const getAllItems = async (): Promise< Item[] > => {
		try {
			// After the changes that the list already shows.
			const groups = await inOrder( () => getAllPosts( postType ) );
			return groups.flatMap( ( { ids, ...group } ) =>
				ids.map( ( id ) => ( { ...PARTIAL_ITEM, ...group, id } ) )
			);
		} catch ( error ) {
			showMessage(
				__(
					'The items could not be selected. Reload the page and try again.'
				)
			);
			throw error;
		}
	};
	const quickEditRowRef = useRef( 0 );
	// All rows render again with a new action, so these stay the same.
	const actions: Action< Item >[] = usePostActions( {
		screen,
		items,
		runAction: useEvent( ( ...args: Parameters< typeof runAction > ) => {
			setSelection( [] );
			runAction( ...args );
		} ),
		onQuickEdit: useEvent( ( posts: Item[] ) => {
			quickEditRowRef.current = items.indexOf( posts[ 0 ] );
			void loadBundle( 'quick-edit' );
			change(
				async () =>
					setQuickEdit(
						await getQuickEdit(
							postType,
							posts.map( ( { id } ) => id )
						)
					),
				__(
					'The form could not be opened. Reload the page and try again.'
				)
			);
		} ),
		onAsk: useEvent( ( asked: Question, run: () => void ) =>
			setQuestion( { ...asked, run } )
		),
		onHomepage: useEvent( () =>
			change( async () => {
				const [ data ] = await Promise.all( [
					getHomepageSettings(),
					// It has both forms.
					loadBundle( 'quick-edit' ),
				] );
				setHomepageSettings( {
					data,
					Form: getRegisteredBundle( 'homepage-settings' )!,
				} );
			}, __( 'The form could not be opened. Reload the page and try again.' ) )
		),
	} );

	// Another page starts at the top, and the element that scrolls stays the same.
	useLayoutEffect( () => {
		document
			.querySelector( '#wp-admin-app .dataviews-layout__container' )
			?.scrollTo( 0, 0 );
	}, [ serverView.page ] );

	const quickEditContext = useMemo(
		() => ( {
			save: saveQuickEdit,
			onClose: () => setQuickEdit( null ),
			onHide: () => focusRow( quickEditRowRef.current ),
		} ),
		[ saveQuickEdit ]
	);

	const homepageContext = useMemo(
		() => ( {
			onClose: () => setHomepageSettings( null ),
			findPages,
			save: saveHomepage,
		} ),
		[ saveHomepage ]
	);

	const [ QuickEditComponent, setQuickEditComponent ] = useState<
		ComponentType< any > | undefined
	>( () => getRegisteredBundle( 'quick-edit' ) );
	useEffect( () => {
		if ( quickEdit && ! QuickEditComponent ) {
			void loadBundle( 'quick-edit' ).then( ( comp ) =>
				setQuickEditComponent( () => comp )
			);
		}
	}, [ quickEdit, QuickEditComponent ] );

	const trashCount = ( activeView === 'trash' && counts.trash ) || 0;

	const links = viewList.map( ( entry ) => ( {
		slug: entry.slug,
		label: entry.title,
		count: counts[ entry.slug ],
		href: entry.url,
	} ) );

	return (
		<AdminScreen
			admin={ admin }
			width={ hasPreview ? 'list' : 'fill' }
			panels={
				hasPreview && (
					<AdminPanel
						title={ __( 'Preview' ) }
						hasHeader={ false }
						isOpen={ isPreviewOpen }
						onClose={ () => setIsPreviewOpen( false ) }
						actions={
							previewed &&
							canEdit( previewed ) && (
								<ButtonLink
									size="compact"
									href={ getEditUrl( previewed ) }
								>
									{ __( 'Edit' ) }
								</ButtonLink>
							)
						}
					>
						{ previewed && (
							<PreviewCanvas
								postType={ postType }
								postId={ previewed.id }
								editUrl={ getEditUrl( previewed ) }
							/>
						) }
					</AdminPanel>
				)
			}
			navigation={
				// The filters say what a narrow list shows, and there is no room for both.
				hasPreview && activeView === 'all'
					? undefined
					: {
							items: [
								...links,
								...screen.pluginViews.map(
									( { label, count, url } ) => ( {
										label,
										count,
										href: url,
									} )
								),
							],
							currentHref: links.find(
								( { slug } ) => slug === activeView
							)?.href,
							ariaLabel: labels.views,
						}
			}
			count={
				total
					? getItemCount(
							// A homepage with the latest posts is not a page.
							items.filter( ( { id } ) => id ).length,
							total,
							screen.itemWords
						)
					: undefined
			}
			actions={ [
				...( trashCount
					? [
							{
								id: 'empty-trash',
								label: __( 'Empty trash' ),
								isPrimary: true,
								onClick: () => setIsEmptyingTrash( true ),
							},
						]
					: [] ),
				...plugins.headerActions,
			] }
		>
			<AdminList
				data={ items }
				fields={ fields }
				view={
					// No column is the one that the list is sorted by then.
					isByRelevance && view.sort === serverView.sort
						? { ...view, sort: undefined }
						: view
				}
				onChangeView={ onChangeView }
				actions={ [ ...actions, ...plugins.actions ] }
				isLoading={
					( admin.isNavigating ||
						admin.isChanging ||
						!! longChange ) &&
					// The next posts are on their way.
					( ! isChanged || ( ! items.length && total > 0 ) )
				}
				paginationInfo={ { ...pagination, totalItems: total } }
				defaultLayouts={ layers.defaultLayouts }
				getItemId={ getItemId }
				getItemLevel={ getItemLevel }
				selection={ previewed ? [ getItemId( previewed ) ] : selection }
				onChangeSelection={ onChangeSelection }
				searchLabel={ labels.search }
				itemWords={ screen.itemWords }
				getAllItems={ total <= MAX_ITEMS ? getAllItems : undefined }
				onReset={ layers.persistedView ? () => save( null ) : false }
				isItemClickable={ canEdit }
				renderItemLink={ renderItemLink }
				emptyTitle={
					activeView === 'trash'
						? labels.notFoundInTrash
						: labels.notFound
				}
				emptyAction={ activeView === 'all' && screen.primaryAction }
				allItems={ counts.all ?? undefined }
				phoneFields={ getPhoneFields }
			/>
			<QuickEditContext.Provider value={ quickEditContext }>
				{ quickEdit && QuickEditComponent && (
					<QuickEditComponent
						{ ...quickEdit }
						context={ quickEditContext }
					/>
				) }
			</QuickEditContext.Provider>
			{ homepageSettings && (
				<homepageSettings.Form
					{ ...homepageSettings.data }
					context={ homepageContext }
				/>
			) }
			{ plugins.modal }
			{ isEmptyingTrash && (
				<ConfirmDialog
					title={ getQuestion( __( 'Empty trash' ) ) }
					label={ __( 'Empty trash' ) }
					isDestructive
					text={ getEmptyText( trashCount, screen.itemWords ) }
					onClose={ () => setIsEmptyingTrash( false ) }
					// WordPress deletes the posts, and comes back with a notice.
					onConfirm={ () =>
						submit( ( send ) =>
							send(
								`${ screen.bulkUrl }&post_status=trash&delete_all=1`
							)
						)
					}
				/>
			) }
			{ question && (
				<ConfirmDialog
					{ ...question }
					onClose={ () => setQuestion( null ) }
					onConfirm={ question.run }
				/>
			) }
		</AdminScreen>
	);
}
