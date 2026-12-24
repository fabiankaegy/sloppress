'use client';

import { Button as WCButton } from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews';
import type { Action, Field } from '@wordpress/dataviews';
import { useLayoutEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { refresh } from '@wordpress/react-server';
import type { ReactNode } from 'react';
import {
	AdminPanel,
	AdminScreen,
	getItemCount,
	movePanels,
	replaceAddress,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { getUserModifications } from '../../packages/views/src/resolve-view';
import {
	getActiveSlug,
	getChangedView,
	getEntrySearch,
	getListUrl,
	getViewLayers,
	isSortedByRelevance,
} from './list-view';
import { EmptyTrash } from './empty-trash';
import { PreviewCanvas } from './preview-canvas';
import { QuickEditContext } from './quick-edit-context';
import { usePostActions } from './post-actions';
import { useRegisteredParts } from './registered-parts';
import type {
	Item,
	ListSearch,
	Pagination,
	Screen,
	ServerFunctions,
	View,
	ViewOverrides,
} from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../../packages/dataviews/build-style/style.css';
import '../admin-app/style.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const getItemId = ( item: Item ) => String( item.id );
const getItemLevel = ( item: Item ) => item.level;
const canEdit = ( item: Item ) => item.actions.includes( 'edit' );
const getEditUrl = ( item: Item ) => `post.php?post=${ item.id }&action=edit`;

/**
 * The posts list. The server renders it with the posts and their cells, and this
 * continues in the browser.
 *
 * @param props
 * @param props.screen          The data of the screen.
 * @param props.view            The view that the posts are for.
 * @param props.items           The posts.
 * @param props.pagination      The number of posts and pages.
 * @param props.serverFunctions The functions from `actions.ts`. They come from the server, so that React knows which
 *                              app to update, also for calls from a dialog, which is outside of the app.
 */
export function PostList( {
	screen,
	view: serverView,
	items,
	pagination,
	serverFunctions,
}: {
	screen: Screen;
	view: View;
	items: Item[];
	pagination: Pagination;
	serverFunctions: ServerFunctions;
} ) {
	const { postType, nonce, search, viewList, labels } = screen;
	const { getFieldElements, saveView } = serverFunctions;
	const layers = useMemo( () => getViewLayers( screen ), [ screen ] );
	const [ selection, setSelection ] = useState< string[] >( [] );
	const admin = useAdminScreen( screen );
	const { navigate, submit, change, showMessage } = admin;
	const [ isEmptyingTrash, setIsEmptyingTrash ] = useState( false );
	const [ quickEdit, setQuickEdit ] = useState< ReactNode >( null );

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

	const save = ( changes: ViewOverrides | null ) =>
		change(
			() => saveView( postType, nonce, changes ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);

	const onChangeView = ( changed: View ) => {
		const newView = getChangedView( changed, view );
		if ( newView.type === view.type ) {
			setView( newView );
		} else {
			movePanels( () => setView( newView ) );
		}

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

	const plugins = useRegisteredParts( {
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
						render: ( { item } ) => <>{ item.cells[ id ] }</>,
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

	const actions: Action< Item >[] = usePostActions( {
		screen,
		runAction: serverFunctions.runAction,
		onQuickEdit: ( posts ) =>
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
			),
		items,
		onDone: ( message ) => {
			setSelection( [] );
			showMessage( message );
		},
	} );

	// Another page starts at the top, and the element that scrolls stays the same.
	useLayoutEffect( () => {
		document
			.querySelector( '#wp-admin-app .dataviews-layout__container' )
			?.scrollTo( 0, 0 );
	}, [ serverView.page ] );

	const quickEditContext = useMemo( () => {
		const onClose = () => setQuickEdit( null );
		return {
			saveQuickEdit: serverFunctions.saveQuickEdit,
			onClose,
			onSaved: ( message: string ) => {
				onClose();
				setSelection( [] );
				showMessage( message );
			},
		};
	}, [ serverFunctions, showMessage ] );

	const trashCount =
		( activeSlug === 'trash' &&
			viewList.find( ( { slug } ) => slug === 'trash' )?.count ) ||
		0;

	const links = viewList.map( ( entry ) => ( {
		slug: entry.slug,
		label: entry.title,
		count: entry.count,
		href: getListUrl(
			getEntrySearch( entry, viewList, postType, screen.userId )
		),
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
						onClose={ () =>
							movePanels( () => setIsPreviewOpen( false ) )
						}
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
								onOpen={ () =>
									navigate( getEditUrl( previewed ) )
								}
							/>
						) }
					</AdminPanel>
				)
			}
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
				pagination.totalItems
					? getItemCount( items.length, pagination.totalItems )
					: undefined
			}
			actions={ [
				...( trashCount
					? [
							{
								id: 'empty-trash',
								label: __( 'Empty Trash' ),
								isPrimary: true,
								onClick: () => setIsEmptyingTrash( true ),
							},
						]
					: [] ),
				...plugins.headerActions,
			] }
		>
			<DataViews
				data={ items }
				fields={ fields }
				view={
					// No column is the one that the list is sorted by then.
					isSortedByRelevance( view, layers.defaultView )
						? { ...view, sort: undefined }
						: view
				}
				onChangeView={ onChangeView }
				actions={ [ ...actions, ...plugins.actions ] }
				isLoading={ admin.isNavigating || admin.isChanging }
				paginationInfo={ pagination }
				defaultLayouts={ layers.defaultLayouts }
				getItemId={ getItemId }
				getItemLevel={ getItemLevel }
				selection={ previewed ? [ getItemId( previewed ) ] : selection }
				onChangeSelection={ onChangeSelection }
				searchLabel={ labels.search }
				onReset={ screen.persistedView ? () => save( null ) : false }
				isItemClickable={ canEdit }
				renderItemLink={ ( { item, ...props } ) => (
					<a { ...props } href={ getEditUrl( item ) }>
						{ props.children }
					</a>
				) }
				empty={ labels.notFound }
			/>
			<QuickEditContext.Provider value={ quickEditContext }>
				{ quickEdit }
			</QuickEditContext.Provider>
			{ plugins.modal }
			{ isEmptyingTrash && (
				<EmptyTrash
					count={ trashCount }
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
		</AdminScreen>
	);
}
