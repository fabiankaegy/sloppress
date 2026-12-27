import { useEvent } from '@wordpress/compose';
import type {
	Action,
	DataViewRenderFieldProps,
	Field,
} from '@wordpress/dataviews';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { ButtonLink } from '@wordpress/ui';
import type {
	ComponentProps,
	ComponentType,
	MouseEvent,
	PointerEvent,
} from 'react';
import {
	AdminPanel,
	AdminScreen,
	Bundle,
	getRegisteredBundle,
	inOrder,
	loadBundle,
	refreshScreen,
	replaceAddress,
	useAdminScreen,
	useBundle,
} from '@wordpress/routes-admin-app';
import {
	changeList,
	focusRow,
	useOptimisticList,
	type ListChange,
	getItemCount,
	AdminList,
} from '@wordpress/routes-admin-app/list';
import { ActionCommands } from './action-commands';
import { getUserModifications } from '../../packages/views/src/resolve-view';
import type { PostFormData } from '../admin-post-form/types';
import { getChangedView, getListUrl, getStatus } from './list-view';
import {
	findPages,
	getAllPosts,
	getFieldElements,
	getHomepageSettings,
	saveView,
} from './functions';
import { PreviewCanvas } from './preview-canvas';
import { getActionParts, usePostActions } from './post-actions';
import { getEdit } from './post-changes';
import type { PostPaneOptions } from '../admin-post-form/post-pane';
import { ConfirmDialog } from '../admin-screen/confirm-dialog';
import {
	getEmptyText,
	getQuestion,
	type Question,
} from '../admin-screen/questions';
import {
	divideViews,
	getMissingText,
	MoreViews,
	ViewControls,
} from './saved-view';
import { getTermsFilter } from './terms-filter';
import { useKnownCells } from './use-known-cells';
import { usePostChanges } from './use-post-changes';
import { useRegisteredParts } from './registered-parts';
import type {
	HomepageSettingsData,
	Item,
	Pagination,
	Screen,
	View,
	ViewOverrides,
} from './types';
import { useListAndDetail } from './use-list-and-detail';
import { usePostDetail } from './use-post-detail';
import { useQuickEdit } from './use-quick-edit';

const getItemId = ( item: Item ) => String( item.id );
const getItemLevel = ( item: Item ) => item.level;
// Not inside of the fields, or all cells are replaced after each answer of the server.
function Cell( { item, field }: DataViewRenderFieldProps< Item > ) {
	return <>{ item.cells[ field.id ] }</>;
}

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

type ItemLinkProps = ComponentProps< 'a' > & { item: Item };

// Outside of the list, because all links render again with a new one.
const renderItemLink = ( { item, children, ...props }: ItemLinkProps ) => (
	<a { ...props } href={ getEditUrl( item ) }>
		{ children }
	</a>
);

/**
 * Runs a function for a click on a link, unless it is one that opens another tab.
 *
 * @param event The click.
 * @param run   The function.
 */
function openInPlace( event: MouseEvent | undefined, run: () => void ) {
	if ( ! event?.metaKey && ! event?.ctrlKey && ! event?.shiftKey ) {
		event?.preventDefault();
		run();
	}
}

/**
 * The posts list.
 *
 * @param props
 * @param props.screen        The data of the screen.
 * @param props.view          The view that the posts are for.
 * @param props.isByRelevance Whether the best matches of the search come first.
 * @param props.items         The posts, as the server has them.
 * @param props.pagination    The number of posts and pages.
 * @param props.form          The form of the post that is open.
 */
export function PostList( {
	screen,
	view: serverView,
	isByRelevance,
	items: shownItems,
	pagination,
	form: serverForm,
}: {
	screen: Screen;
	view: View;
	isByRelevance: boolean;
	items: Item[];
	pagination: Pagination;
	form: PostFormData | null;
} ) {
	const { postType, search, viewList, activeView, layers, labels, hasForm } =
		screen;
	const serverItems = useKnownCells( shownItems, serverView );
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
	const [ homepageSettings, setHomepageSettings ] = useState< {
		data: HomepageSettingsData;
		Form: ComponentType< any >;
	} | null >( null );

	/** The row of the homepage settings, which does not have the focus while they load. */
	const homepageRowRef = useRef< number | null >( null );
	useEffect( () => {
		if ( ! homepageSettings && homepageRowRef.current !== null ) {
			focusRow( homepageRowRef.current );
			homepageRowRef.current = null;
		}
	}, [ homepageSettings ] );

	// The controls show a change at once, and the posts follow.
	const [ view, setView ] = useState( serverView );
	const [ lastServerView, setLastServerView ] = useState( serverView );
	const [ lastSlug, setLastSlug ] = useState( activeView );
	// While a change is on its way, an answer can be older than what someone chose since then.
	if (
		serverView !== lastServerView &&
		( ! admin.isChanging || activeView !== lastSlug )
	) {
		setLastServerView( serverView );
		setView( serverView );
	}
	if ( activeView !== lastSlug ) {
		setLastSlug( activeView );
		setSelection( [] );
	}

	// Posts without content have their form next to the list instead.
	const detail = usePostDetail( {
		screen,
		items: serverItems,
		serverForm,
		view: `${ activeView } ${ serverView.type }`,
		admin,
	} );
	const hasPane = view.type === 'list' && hasForm;

	// The list has a preview of one post next to it, and there is always one.
	const [ isPreviewOpen, setIsPreviewOpen ] = useState( false );
	const hasPreview = view.type === 'list' && ! hasForm;
	const previewed = hasPreview
		? ( items.findLast( ( item ) =>
				selection.includes( getItemId( item ) )
			) ??
			items.find( ( item ) => getItemId( item ) === search.post ) ??
			items[ 0 ] )
		: undefined;

	const onChangeSelection = ( ids: string[] ) => {
		if ( hasPane ) {
			if ( ids[ 0 ] ) {
				detail.select( Number( ids[ 0 ] ) );
			}
			return;
		}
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

	let shownSelection = selection;
	if ( hasPane ) {
		shownSelection = [ String( detail.selected ?? '' ) ];
	} else if ( previewed ) {
		shownSelection = [ getItemId( previewed ) ];
	}

	const save = ( changes: ViewOverrides | null ) =>
		change(
			// One after another. Otherwise, the answer to an older change can come last, and take back the newer one.
			() => inOrder( () => saveView( postType, changes ) ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);

	const onChangeView = ( changed: View ) => {
		const newView = getChangedView( changed, view, layers.defaultView );
		if ( newView.type !== view.type ) {
			if ( ! detail.canClose() ) {
				return;
			}
			detail.clear();
		}
		setView( newView );

		const url = detail.stay( {
			s: newView.search || undefined,
			paged:
				( newView.page ?? 1 ) > 1 ? String( newView.page ) : undefined,
			post: undefined,
		} );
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

	/** Shows everything of the tab again, or a saved view as it is. */
	const onReset = () =>
		activeView.startsWith( 'saved-' )
			? void save( null )
			: onChangeView( {
					...view,
					page: 1,
					search: '',
					filters: view.filters?.filter(
						( { isLocked } ) => isLocked
					),
				} );

	const plugins = useRegisteredParts< Item >( {
		screen,
		onChange: () => {
			setSelection( [] );
			change( refreshScreen );
		},
		onMessage: showMessage,
	} );

	const hasLockedStatus =
		! activeView.startsWith( 'saved-' ) &&
		!! layers.activeViewOverrides?.filters?.some(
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
						render: Cell,
						...plugins.fields.find( ( part ) => part.id === id ),
						// The tab has one.
						...( id === 'status' &&
							hasLockedStatus && { filterBy: false } ),
					};
				}
			),
		[ screen.fields, plugins.fields, getElements, hasLockedStatus ]
	);

	const shownStatus = getStatus( {
		view: layers.activeViewOverrides ?? undefined,
	} );
	const { runAction, saveQuickEdit, saveHomepage } = usePostChanges( {
		admin,
		screen,
		items,
		showChange,
		setLongChange,
		shownStatus,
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
	const quickEdit = useQuickEdit( {
		screen,
		items,
		showMessage,
		save: saveQuickEdit,
	} );
	// All rows render again with a new action, so these stay the same.
	const onEdit = useEvent( ( { id }: Item ) => void detail.select( id ) );
	const allActions: Action< Item >[] = usePostActions( {
		screen,
		items,
		runAction: useEvent( ( ...args: Parameters< typeof runAction > ) => {
			setSelection( [] );
			runAction( ...args );
		} ),
		onQuickEdit: useEvent( ( posts: Item[] ) =>
			quickEdit.open( posts.map( ( { id } ) => id ) )
		),
		onAsk: useEvent( ( asked: Question, run: () => void ) =>
			setQuestion( { ...asked, run } )
		),
		onHomepage: useEvent( ( [ item ]: Item[] ) =>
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
				homepageRowRef.current = items.indexOf( item );
			}, __( 'The form could not be opened. Reload the page and try again.' ) )
		),
		onEdit: hasForm ? onEdit : undefined,
	} );
	const actions = useMemo(
		() =>
			hasPane
				? // The form is there already.
					allActions.filter( ( { id } ) => id !== 'quick-edit' )
				: allActions,
		[ hasPane, allActions ]
	);

	const prepare = useEvent( detail.prepare );
	const renderLink = useMemo(
		() =>
			! hasForm
				? renderItemLink
				: ( { item, children, ...props }: ItemLinkProps ) => (
						<a
							{ ...props }
							onPointerOver={ ( event: PointerEvent ) => {
								// The app would load the page of the form.
								event.stopPropagation();
								prepare( item.id );
							} }
							onPointerLeave={ () => prepare() }
							onClick={ ( event ) =>
								openInPlace( event, () => onEdit( item ) )
							}
							href={ getEditUrl( item ) }
						>
							{ children }
						</a>
					),
		[ hasForm, prepare, onEdit ]
	);

	// Another page starts at the top, and the element that scrolls stays the same.
	useLayoutEffect( () => {
		document
			.querySelector( '#wp-admin-app .dataviews-layout__container' )
			?.scrollTo( 0, 0 );
	}, [ serverView.page ] );

	const homepageContext = useMemo(
		() => ( {
			onClose: () => setHomepageSettings( null ),
			findPages,
			save: saveHomepage,
		} ),
		[ saveHomepage ]
	);

	const hasFormFile = !! useBundle( 'post-form', !! detail.shown );
	const split = useListAndDetail( {
		isDetailOpen: detail.isOpen,
		isLoading: detail.isLoading || ! hasFormFile,
		getUrl: ( index ) => detail.getUrl( items[ index ].id ),
		onIntent: ( index ) =>
			detail.prepare(
				hasPane && items[ index ] && canEdit( items[ index ] )
					? items[ index ].id
					: undefined
			),
		onMove: ( index ) => detail.moveTo( items[ index ].id ),
		onEnter: ( index ) => detail.select( items[ index ].id ),
	} );

	const paneOptions: PostPaneOptions = {
		change,
		showMessage,
		onEdit: detail.onEdit,
		onUnsaved: detail.form.onUnsaved,
		onSaving: ( { id, statuses }, changes, request ) => {
			showChange(
				getEdit(
					screen,
					items.filter( ( item ) => item.id === id ),
					{
						...changes,
						statusLabel: statuses[ changes.status ],
					},
					shownStatus
				)
			);
			detail.form.onRequest(
				request.then(
					( result ) => ! ( 'lockedBy' in result ) && ! result.error,
					() => false
				)
			);
		},
		onSaved: ( { item }, isFirstSave ) => {
			if ( isFirstSave ) {
				detail.onCreated( item.id );
			}
		},
		onTrash: ( { id, title, status } ) =>
			runAction(
				'move-to-trash',
				// The action only needs these, and the post can be on another page of the list.
				[ { id, title, status } as Item ],
				getActionParts()[ 'move-to-trash' ].getMessage
			),
		isOpen: ! hasPane || detail.isOpen,
		canClose: ! hasPane,
		onClose: hasPane ? detail.back : detail.close,
		panelProps: hasPane ? split.detail : undefined,
	};
	const form = hasFormFile && detail.shown && (
		<Bundle
			key={ detail.shown.key }
			name="post-form"
			props={ { data: detail.shown.data, options: paneOptions } }
		/>
	);

	const trashCount = ( activeView === 'trash' && counts.trash ) || 0;

	const { tabs, inMenu } = divideViews( viewList );
	const links = tabs.map( ( entry ) => ( {
		slug: entry.slug,
		label: entry.title,
		count: counts[ entry.slug ],
		href: entry.url,
	} ) );

	// What is next to the list: a preview of the post, or its form.
	const preview = hasPreview && (
		<AdminPanel
			title={ __( 'Preview' ) }
			hasHeader={ false }
			isOpen={ isPreviewOpen }
			onClose={ () => setIsPreviewOpen( false ) }
			actions={
				previewed &&
				canEdit( previewed ) && (
					<ButtonLink size="compact" href={ getEditUrl( previewed ) }>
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
	);
	const pane =
		hasPane &&
		( hasFormFile || ! detail.shown ) &&
		( form || (
			<AdminPanel
				title={ labels.edit }
				hasHeader={ false }
				hasPadding
				isEmpty
				isOpen={ detail.isOpen }
				onClose={ detail.back }
				panelProps={ split.detail }
			>
				<p className="admin-post-list__no-form">
					{ items.length
						? __( 'Select an item to edit it.' )
						: labels.notFound }
				</p>
			</AdminPanel>
		) );

	const { primaryAction } = screen;

	return (
		<AdminScreen
			admin={ {
				...admin,
				isChanging:
					admin.isChanging || detail.isLoading || quickEdit.isLoading,
				...( hasForm && {
					screen: { ...screen, primaryAction: null },
				} ),
			} }
			width={ view.type === 'list' ? 'list' : 'fill' }
			panels={ preview || pane }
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
							end: inMenu.length > 0 && (
								<MoreViews
									views={ inMenu }
									activeView={ activeView }
								/>
							),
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
				...( hasForm && primaryAction
					? [
							{
								id: 'primary-action',
								label: primaryAction.label,
								isPrimary: true,
								variant: 'primary' as const,
								hasPlus: true,
								href: primaryAction.url,
								onClick: ( event?: MouseEvent ) =>
									openInPlace( event, () => {
										if ( detail.create() && hasPane ) {
											split.focusDetail();
										}
									} ),
							},
						]
					: [] ),
			] }
		>
			{ /* The list has the roles and the focus. This only listens to it. */ }
			<div
				{ ...( hasPane ? split.list : {} ) }
				className="admin-post-list__items"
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
					selection={ shownSelection }
					onChangeSelection={ onChangeSelection }
					searchLabel={ labels.search }
					itemWords={ screen.itemWords }
					getAllItems={ total <= MAX_ITEMS ? getAllItems : undefined }
					onReset={
						layers.persistedView ? () => save( null ) : false
					}
					isItemClickable={ canEdit }
					renderItemLink={ renderLink }
					emptyTitle={
						( activeView === 'trash' && labels.notFoundInTrash ) ||
						( screen.missing.length > 0 &&
							__( 'This view is closed' ) ) ||
						labels.notFound
					}
					emptyAction={ activeView === 'all' && screen.primaryAction }
					allItems={ counts.all ?? undefined }
					phoneFields={
						// A saved view has its own columns for what matters.
						activeView.startsWith( 'saved-' )
							? undefined
							: getPhoneFields
					}
					sentence={ {
						items: screen.itemWords[ 1 ].replace( '%s', '' ).trim(),
						allItems: screen.allItems,
						missing: screen.missing,
						isByRelevance:
							isByRelevance && view.sort === serverView.sort,
						children: (
							<ViewControls
								key={ activeView }
								admin={ admin }
								screen={ screen }
								view={ view }
								onReset={ onReset }
							/>
						),
					} }
					noMatchText={ getMissingText( screen ) }
				/>
			</div>
			{ ! hasPane && detail.isOpen && ! detail.isLoading && form }
			<ActionCommands
				actions={ [ ...actions, ...plugins.actions ] }
				items={ items.filter( ( item ) =>
					shownSelection.includes( getItemId( item ) )
				) }
				getTitle={ ( { title } ) => title || __( '(no title)' ) }
			/>
			{ quickEdit.forms.map( ( { key, data, context } ) => (
				<Bundle
					key={ key }
					name={ data.needsControls ? 'post-form' : 'quick-edit' }
					props={ { ...data, context } }
				/>
			) ) }
			{ homepageSettings && (
				<homepageSettings.Form
					{ ...homepageSettings.data }
					context={ homepageContext }
				/>
			) }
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
