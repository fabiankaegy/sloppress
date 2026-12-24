'use client';

import { Button as WCButton } from '@wordpress/components';
import type {
	Action,
	DataViewRenderFieldProps,
	Field,
} from '@wordpress/dataviews';
import {
	Suspense,
	useCallback,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import { refresh } from '@wordpress/react-server';
import { useEvent } from '@wordpress/compose';
import type { MouseEvent, PointerEvent, ReactNode } from 'react';
import {
	ActionCommands,
	AdminPanel,
	AdminScreen,
	focusRow,
	callServer,
	changeList,
	getItemCount,
	inOrder,
	ListDrawer,
	movePanels,
	openLink,
	replaceAddress,
	useAdminScreen,
	useListAndDetail,
	useOptimisticList,
	type ListChange,
} from '@wordpress/routes-admin-app';
import { AdminList } from '@wordpress/routes-admin-app/list';
import { getUserModifications } from '../../packages/views/src/resolve-view';
import {
	getActiveSlug,
	getChangedView,
	getEntrySearch,
	getListUrl,
	getStatus,
	getViewLayers,
	isSortedByRelevance,
} from './list-view';
import { HomepageContext } from './homepage-context';
import { PreviewCanvas } from './preview-canvas';
import { usePostActions } from './post-actions';
import { ConfirmDialog } from '../admin-screen/confirm-dialog';
import {
	getEmptyText,
	getQuestion,
	type Question,
} from '../admin-screen/questions';
import { getEdit } from './post-changes';
import { PostPaneContext, type PostPaneOptions } from './post-pane-context';
import { QuickEditContext } from './quick-edit-context';
import { useKnownCells } from './use-known-cells';
import { usePostChanges } from './use-post-changes';
import { useRegisteredParts } from './registered-parts';
import type {
	Item,
	Pagination,
	PostDetail,
	Screen,
	ServerFunctions,
	View,
	ViewOverrides,
} from './types';
import { usePostDetail } from './use-post-detail';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../../packages/dataviews/build-style/style.css';
import '../admin-app/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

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

/**
 * Runs a function for a click on a link, unless it is one that opens another tab.
 *
 * @param event The click.
 * @param run   The function.
 */
function openInPlace( event: MouseEvent, run: () => void ) {
	if ( ! event.metaKey && ! event.ctrlKey && ! event.shiftKey ) {
		event.preventDefault();
		run();
	}
}

// Not inside of the fields, or all cells are replaced after each answer of the server.
function Cell( { item, field }: DataViewRenderFieldProps< Item > ) {
	return <>{ item.cells[ field.id ] }</>;
}

/**
 * The posts list. The server renders it with the posts and their cells, and this
 * continues in the browser.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.view            The view that the posts are for.
 * @param props.items           The posts, as the server has them.
 * @param props.pagination      The number of posts and pages.
 * @param props.detail          The form of the post that is open.
 * @param props.serverFunctions The functions from `actions.ts`. They come from the server, so that React knows which
 *                              app to update, also for calls from a dialog, which is outside of the app.
 */
export function PostList( {
	screen,
	view: serverView,
	items: shownItems,
	pagination,
	detail: serverDetail,
	serverFunctions,
}: {
	screen: Screen;
	view: View;
	items: Item[];
	pagination: Pagination;
	detail: PostDetail | null;
	serverFunctions: ServerFunctions;
} ) {
	const { postType, nonce, search, viewList, labels } = screen;
	const { getFieldElements, saveView } = serverFunctions;
	const serverItems = useKnownCells( shownItems, serverView );
	const layers = useMemo( () => getViewLayers( screen ), [ screen ] );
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
	const [ quickEdit, setQuickEdit ] = useState< ReactNode >( null );
	const [ homepageSettings, setHomepageSettings ] =
		useState< ReactNode >( null );

	// The controls show a change at once, and the posts follow.
	const [ view, setView ] = useState( serverView );
	const [ lastServerView, setLastServerView ] = useState( serverView );
	const activeSlug = getActiveSlug( search, viewList );
	const [ lastSlug, setLastSlug ] = useState( activeSlug );
	if ( serverView !== lastServerView ) {
		setLastServerView( serverView );
		setView( serverView );
	}
	if ( activeSlug !== lastSlug ) {
		setLastSlug( activeSlug );
		setSelection( [] );
	}

	// Posts without content have their form next to the list instead.
	const detail = usePostDetail( {
		screen,
		items: serverItems,
		serverDetail,
		view: `${ activeSlug } ${ serverView.type }`,
		serverFunctions,
		admin,
	} );
	const hasPane = view.type === 'list' && screen.hasForm;

	// The list has a preview of one post next to it, and there is always one.
	const [ isPreviewOpen, setIsPreviewOpen ] = useState( false );
	const hasPreview = view.type === 'list' && ! screen.hasForm;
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
			movePanels( () => setIsPreviewOpen( true ) );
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
			() => saveView( postType, nonce, changes ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);

	const onChangeView = ( changed: View ) => {
		const newView = getChangedView( changed, view, layers.defaultView );
		if ( newView.type === view.type ) {
			setView( newView );
		} else {
			if ( ! detail.canClose() ) {
				return;
			}
			movePanels( () => {
				detail.clear();
				setView( newView );
			} );
		}

		const url = detail.stay( {
			s: newView.search || undefined,
			paged:
				( newView.page ?? 1 ) > 1 ? String( newView.page ) : undefined,
			post: undefined,
		} );
		const isNewUrl =
			( newView.page ?? 1 ) !== view.page ||
			( newView.search ?? '' ) !== view.search;
		const changes = getUserModifications( newView, layers );
		if (
			JSON.stringify( changes ) === JSON.stringify( layers.persistedView )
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
			change( async () => refresh() );
		},
		onMessage: showMessage,
	} );

	const hasLockedStatus = !! layers.activeViewOverrides?.filters?.some(
		( { field } ) => field === 'status'
	);
	const fields = useMemo(
		() =>
			screen.fields.map(
				( { hasElements, registered, ...field } ): Field< Item > => {
					const { id } = field;
					return {
						...field,
						...( hasElements && {
							getElements: () =>
								getFieldElements( postType, nonce, id ),
						} ),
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
		[
			screen.fields,
			plugins.fields,
			postType,
			nonce,
			getFieldElements,
			hasLockedStatus,
		]
	);

	const shownStatus = getStatus( { view: layers.activeViewOverrides } );
	const { runAction, saveQuickEdit, saveHomepage } = usePostChanges( {
		admin,
		screen,
		items,
		showChange,
		setLongChange,
		shownStatus,
		serverFunctions,
	} );
	/** Returns all posts that match, with only what the actions of core need. */
	const getAllItems = async (): Promise< Item[] > => {
		try {
			// After the changes that the list already shows.
			const groups = await inOrder( () =>
				callServer( () =>
					serverFunctions.getAllPosts( postType, nonce )
				)
			);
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
	const onQuickEdit = useCallback(
		( posts: Item[] ) => {
			quickEditRowRef.current = items.indexOf( posts[ 0 ] );
			change(
				async () =>
					setQuickEdit(
						await serverFunctions.openQuickEdit(
							postType,
							nonce,
							posts.map( ( { id } ) => id )
						)
					),
				__(
					'The form could not be opened. Reload the page and try again.'
				)
			);
		},
		[ items, change, nonce, postType, serverFunctions ]
	);
	const actions: Action< Item >[] = usePostActions( {
		screen,
		items,
		// The same function each time, or all rows would render again when someone selects one.
		runAction: useEvent( ( ...args: Parameters< typeof runAction > ) => {
			setSelection( [] );
			runAction( ...args );
		} ),
		onAsk: useCallback(
			( asked, run ) => setQuestion( { ...asked, run } ),
			[]
		),
		onQuickEdit,
		onEdit: screen.hasForm ? ( { id } ) => detail.select( id ) : undefined,
		onHomepage: useCallback(
			() =>
				change(
					async () =>
						setHomepageSettings(
							await serverFunctions.openHomepageSettings( nonce )
						),
					__(
						'The form could not be opened. Reload the page and try again.'
					)
				),
			[ change, nonce, serverFunctions ]
		),
	} );

	// Another page starts at the top, and the element that scrolls stays the same.
	const lastPageRef = useRef( serverView.page );
	useLayoutEffect( () => {
		// A new list is there already. The browser would have to calculate all of it right now.
		if ( serverView.page !== lastPageRef.current ) {
			lastPageRef.current = serverView.page;
			document
				.querySelector( '#wp-admin-app .dataviews-layout__container' )
				?.scrollTo( 0, 0 );
		}
	}, [ serverView.page ] );

	const quickEditContext = useMemo(
		() => ( {
			save: saveQuickEdit,
			onClose: () => setQuickEdit( null ),
			onHide: () => focusRow( quickEditRowRef.current ),
		} ),
		[ saveQuickEdit ]
	);

	const split = useListAndDetail( {
		isDetailOpen: detail.isOpen,
		isLoading: detail.isLoading,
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
		savePost: serverFunctions.savePost,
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
		// The action only needs these, and the post can be on another page of the list.
		onDelete: ( id, title ) => {
			const item = items.find( ( post ) => post.id === id );
			const action = actions.find(
				( entry ) => entry.id === 'move-to-trash'
			);
			if ( action && 'callback' in action ) {
				action.callback( [ item ?? ( { id, title } as Item ) ], {
					registry: undefined,
					onActionPerformed: undefined,
				} );
			}
		},
		isOpen: ! hasPane || detail.isOpen,
		canClose: ! hasPane,
		onClose: hasPane ? detail.back : detail.close,
		panelProps: hasPane ? split.detail : undefined,
	};
	const form = detail.shown && (
		<PostPaneContext.Provider
			key={ detail.shown.key }
			value={ paneOptions }
		>
			{ detail.shown.form }
		</PostPaneContext.Provider>
	);
	const homepageContext = useMemo(
		() => ( {
			onClose: () => setHomepageSettings( null ),
			findPages: ( text: string ) =>
				serverFunctions.findPages( nonce, text ),
			save: saveHomepage,
		} ),
		[ nonce, serverFunctions, saveHomepage ]
	);

	const trashCount = ( activeSlug === 'trash' && counts.trash ) || 0;

	const links = viewList.map( ( entry ) => ( {
		slug: entry.slug,
		label: entry.title,
		count: counts[ entry.slug ],
		href: getListUrl(
			getEntrySearch( entry, viewList, postType, screen.userId )
		),
	} ) );

	// What is next to the list: a preview of the post, or its form.
	const preview = hasPreview && (
		<AdminPanel
			title={ __( 'Preview' ) }
			hasHeader={ false }
			isOpen={ isPreviewOpen }
			onClose={ () => movePanels( () => setIsPreviewOpen( false ) ) }
			actions={
				previewed &&
				canEdit( previewed ) && (
					<WCButton
						variant="primary"
						size="compact"
						href={ getEditUrl( previewed ) }
					>
						{ __( 'Edit' ) }
					</WCButton>
				)
			}
		>
			{ previewed && (
				<PreviewCanvas
					postType={ postType }
					postId={ previewed.id }
					editUrl={
						canEdit( previewed )
							? getEditUrl( previewed )
							: undefined
					}
					onOpen={ () => navigate( getEditUrl( previewed ) ) }
				/>
			) }
		</AdminPanel>
	);
	const pane =
		hasPane &&
		( form ? (
			// Its code can load later than that of the list, which would start again without this.
			<Suspense fallback={ null }>{ form }</Suspense>
		) : (
			<AdminPanel
				title={ labels.edit }
				hasHeader={ false }
				hasPadding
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
				isChanging: admin.isChanging || detail.isLoading,
				screen: screen.hasForm
					? { ...screen, primaryAction: null }
					: screen,
			} }
			header={
				screen.hasForm && primaryAction
					? {
							actions: (
								<WCButton
									variant="primary"
									size="compact"
									icon={ plus }
									href={ primaryAction.url }
									onClick={ ( event: MouseEvent ) =>
										openInPlace( event, () => {
											if ( detail.create() && hasPane ) {
												split.focusDetail();
											}
										} )
									}
								>
									{ primaryAction.label }
								</WCButton>
							),
						}
					: undefined
			}
			width={ view.type === 'list' ? 'list' : 'fill' }
			panels={ preview || pane }
			navigation={
				// The filters say what a narrow list shows, and there is no room for both.
				hasPreview && activeSlug === 'all'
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
								( { slug } ) => slug === activeSlug
							)?.href,
							ariaLabel: labels.views,
						}
			}
			count={
				total
					? getItemCount(
							// A homepage with the latest posts is not a page.
							items.filter( ( { id } ) => id ).length,
							total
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
						isSortedByRelevance( view, layers.defaultView )
							? { ...view, sort: undefined }
							: view
					}
					onChangeView={ onChangeView }
					actions={ [
						// The form is there already.
						...( hasPane
							? actions.filter(
									( { id } ) => id !== 'quick-edit'
								)
							: actions ),
						...plugins.actions,
					] }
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
					onReset={
						screen.persistedView ? () => save( null ) : false
					}
					isItemClickable={ canEdit }
					renderItemLink={ ( { item, ...props } ) => (
						<a
							{ ...props }
							onClick={ ( { nativeEvent } ) =>
								openLink( nativeEvent )
							}
							{ ...( screen.hasForm && {
								onPointerOver: ( event: PointerEvent ) => {
									// The app would load the page of the form.
									event.stopPropagation();
									detail.prepare( item.id );
								},
								onPointerLeave: () => detail.prepare(),
								onClick: ( event: MouseEvent ) =>
									openInPlace( event, () =>
										detail.select( item.id )
									),
							} ) }
							href={ getEditUrl( item ) }
						>
							{ props.children }
						</a>
					) }
					searchLabel={ labels.search }
					getAllItems={ total <= MAX_ITEMS ? getAllItems : undefined }
					emptyTitle={
						activeSlug === 'trash'
							? labels.notFoundInTrash
							: labels.notFound
					}
					emptyAction={ activeSlug === 'all' && screen.primaryAction }
					allItems={ counts.all ?? undefined }
					phoneFields={ getPhoneFields }
				/>
			</div>
			<ActionCommands
				actions={ [ ...actions, ...plugins.actions ] }
				items={
					previewed
						? [ previewed ]
						: items.filter( ( item ) =>
								selection.includes( getItemId( item ) )
							)
				}
				getTitle={ ( { title } ) => title || __( '(no title)' ) }
			/>
			{ ! hasPane && detail.isOpen && ! detail.isLoading && form && (
				<Suspense fallback={ null }>
					<ListDrawer label={ labels.edit } onClose={ detail.close }>
						{ form }
					</ListDrawer>
				</Suspense>
			) }
			<QuickEditContext.Provider value={ quickEditContext }>
				{ quickEdit }
			</QuickEditContext.Provider>
			<HomepageContext.Provider value={ homepageContext }>
				{ homepageSettings }
			</HomepageContext.Provider>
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
