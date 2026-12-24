'use client';

import { DataViews } from '@wordpress/dataviews';
import type { Action, Field } from '@wordpress/dataviews';
import {
	useLayoutEffect,
	useMemo,
	useState,
	useTransition,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { refresh } from '@wordpress/react-server';
import type { ReactNode } from 'react';
import {
	AdminScreen,
	invalidateScreens,
	useAdminNavigation,
	useSnackbars,
} from '@wordpress/routes-admin-app';
import { getUserModifications } from '../../packages/views/src/resolve-view';
import {
	getActiveSlug,
	getEntrySearch,
	getListUrl,
	getViewLayers,
	isSortedByRelevance,
} from './list-view';
import { EmptyTrash } from './empty-trash';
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
	const [ isPending, startTransition ] = useTransition();
	const [ selection, setSelection ] = useState< string[] >( [] );
	const messages = useSnackbars();
	const { navigate, submit, isNavigating } = useAdminNavigation( screen, {
		onMessage: messages.addSnackbar,
	} );
	const [ isEmptyingTrash, setIsEmptyingTrash ] = useState( false );
	const [ quickEdit, setQuickEdit ] = useState< ReactNode >( null );
	const [ isOpening, startOpening ] = useTransition();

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

	const save = ( changes: ViewOverrides | null ) =>
		startTransition( async () => {
			try {
				await saveView( postType, nonce, changes );
				invalidateScreens();
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( error );
				messages.addSnackbar(
					__(
						'The view could not be saved. Reload the page and try again.'
					)
				);
			}
		} );

	const onChangeView = ( changed: View ) => {
		const newView = { ...changed, sort: changed.sort ?? view.sort };
		setView( newView );

		const url = getListUrl( {
			...search,
			s: newView.search || undefined,
			paged:
				( newView.page ?? 1 ) > 1 ? String( newView.page ) : undefined,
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
			window.history.replaceState( window.history.state, '', url );
		}
		save( changes ?? null );
	};

	const plugins = useRegisteredParts( {
		screen,
		onChange: () => {
			invalidateScreens();
			setSelection( [] );
			startTransition( () => refresh() );
		},
		onMessage: messages.addSnackbar,
	} );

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
					};
				}
			),
		[ screen.fields, plugins.fields, postType, nonce, getFieldElements ]
	);

	const actions: Action< Item >[] = usePostActions( {
		screen,
		runAction: serverFunctions.runAction,
		onQuickEdit: ( posts ) =>
			startOpening( async () => {
				try {
					setQuickEdit(
						await serverFunctions.openQuickEdit(
							postType,
							nonce,
							posts.map( ( { id } ) => id )
						)
					);
				} catch ( error ) {
					// eslint-disable-next-line no-console
					console.error( error );
					messages.addSnackbar(
						__(
							'The form could not be opened. Reload the page and try again.'
						)
					);
				}
			} ),
		items,
		onDone: ( message ) => {
			setSelection( [] );
			messages.addSnackbar( message );
		},
	} );

	// Another page starts at the top, and the element that scrolls stays the same.
	useLayoutEffect( () => {
		document
			.querySelector( '#wp-admin-app .dataviews-layout__container' )
			?.scrollTo( 0, 0 );
	}, [ serverView.page ] );

	const { addSnackbar } = messages;
	const quickEditContext = useMemo( () => {
		const onClose = () => setQuickEdit( null );
		return {
			saveQuickEdit: serverFunctions.saveQuickEdit,
			onClose,
			onSaved: ( message: string ) => {
				onClose();
				setSelection( [] );
				addSnackbar( message );
			},
		};
	}, [ serverFunctions, addSnackbar ] );

	const trashCount =
		( activeSlug === 'trash' &&
			viewList.find( ( { slug } ) => slug === 'trash' )?.count ) ||
		0;

	// Like in the classic list, a view without posts has no link.
	const links = viewList
		.filter(
			( { slug, count } ) =>
				count !== 0 || slug === 'all' || slug === activeSlug
		)
		.map( ( entry ) => ( {
			slug: entry.slug,
			label:
				typeof entry.count === 'number'
					? sprintf(
							/* translators: 1: Name of a view, such as "Drafts". 2: Number of posts. */
							__( '%1$s (%2$s)' ),
							entry.title,
							entry.count.toLocaleString()
						)
					: entry.title,
			href: getListUrl(
				getEntrySearch( entry, viewList, postType, screen.userId )
			),
		} ) );

	return (
		<AdminScreen
			data={ screen }
			navigation={ {
				items: [
					...links,
					...screen.pluginViews.map( ( { label, url } ) => ( {
						label,
						href: url,
					} ) ),
				],
				currentHref: links.find( ( { slug } ) => slug === activeSlug )
					?.href,
				ariaLabel: labels.views,
			} }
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
			isNavigating={ isNavigating || isOpening }
			messages={ messages }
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
				isLoading={ isPending || isNavigating }
				paginationInfo={ pagination }
				defaultLayouts={ layers.defaultLayouts }
				getItemId={ getItemId }
				getItemLevel={ getItemLevel }
				selection={ selection }
				onChangeSelection={ setSelection }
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
