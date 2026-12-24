import {
	Link,
	useNavigate,
	useSearch,
	privateApis as routePrivateApis,
} from '@wordpress/route';
import { useView, useViewConfig } from '@wordpress/views';
import { DataViews } from '@wordpress/dataviews';
import type { Action, Field } from '@wordpress/dataviews';
import { Page } from '@wordpress/admin-ui';
import {
	store as coreStore,
	privateApis as coreDataPrivateApis,
} from '@wordpress/core-data';
import type { Post } from '@wordpress/core-data';
import {
	Button as WCButton,
	DropdownMenu,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { useCommand } from '@wordpress/commands';
import { useViewportMatch } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { __, sprintf } from '@wordpress/i18n';
import type { ComponentProps, MouseEvent } from 'react';
import { drawerRight, listView, moreVertical } from '@wordpress/icons';
import { addQueryArgs } from '@wordpress/url';
import { unlock } from '@wordpress/routes-lock-unlock';
import type { ViewListEntry } from '../post-list/view-utils';
import { PostDate } from './date-field';
import { EmptyTrash } from './empty-trash';
import {
	getActiveSlug,
	getColumnTaxonomies,
	getEntrySearch,
	getListQuery,
	getStatus,
	getViewParams,
	isSortedByRelevance,
	type ListSearch,
} from './list-view';
import {
	AdminNotices,
	getPluginFields,
	usePluginActions,
	usePluginRows,
} from './plugin-content';
import PostDrawer from './post-drawer';
import QuickEditDrawer from './quick-edit-drawer';
import type { ScreenData } from './screen-data';
import {
	getListActions,
	isolateField,
	useHeaderActions,
} from './registered-parts';
import styles from './style.module.css';
import { getTaxonomyFields, useTermNames } from './taxonomy-fields';

const { useLoaderData } = unlock( routePrivateApis );
const { useEntityRecordsWithPermissions } = unlock( coreDataPrivateApis );
const { usePostActions, usePostFields } = unlock( editorPrivateApis );

const ROUTE = { from: '/edit.php' } as const;

interface AdminScreen {
	data: ScreenData;
	notices: HTMLElement;
}

const getItemId = ( item: Post ) => String( item.id );
const getItemLevel = ( item: Post ) =>
	( item as { level?: number } ).level ?? 0;

/** The title of posts that have none, because the title has the link to the post. */
const noTitleField: Field< Post > = {
	id: 'title',
	label: __( 'Title' ),
	getValue: () => __( '(no title)' ),
	enableSorting: false,
	filterBy: false,
};
const isTrashed = ( item: Post ) => ( item.status as string ) === 'trash';

function ViewLink( { href, ...props }: ComponentProps< 'a' > ) {
	// The view of a plugin, which opens the classic list.
	if (
		! href?.startsWith( 'edit.php' ) ||
		href.includes( 'filter_action' )
	) {
		return (
			<a { ...props } href={ href }>
				{ props.children }
			</a>
		);
	}
	const query = new URLSearchParams( href?.split( '?' )[ 1 ] );
	return (
		<Link
			{ ...props }
			to="/edit.php"
			search={ Object.fromEntries( query ) as any }
			// Or else "All" is current as well, since every URL includes its query.
			activeOptions={ { exact: true } }
		/>
	);
}

function PostList( {
	screen,
	notices,
}: {
	screen: ScreenData;
	notices: HTMLElement;
} ) {
	const { postType } = screen;
	const search: ListSearch = useSearch( ROUTE );
	const navigate = useNavigate();
	const { invalidateResolution } = useDispatch( coreStore );
	const [ selection, setSelection ] = useState< string[] >( [] );
	const [ quickEditIds, setQuickEditIds ] = useState< string[] >( [] );

	// The route loader has resolved all of these.
	const config = useViewConfig( { kind: 'postType', name: postType } );
	const viewList: ViewListEntry[] = useMemo(
		() =>
			( config.view_list ?? [] ).filter(
				( { slug }: ViewListEntry ) =>
					! screen.removed.views.includes( slug )
			),
		[ config.view_list, screen ]
	);
	const { postTypeObject, taxonomies, canCreate } = useSelect(
		( select ) => {
			const { getPostType, getTaxonomies, canUser } = select( coreStore );
			const type = getPostType( postType );
			return {
				postTypeObject: type,
				taxonomies: type?.taxonomies?.length
					? getTaxonomies( { type: postType } )
					: null,
				canCreate: canUser( 'create', {
					kind: 'postType',
					name: postType,
				} ),
			};
		},
		[ postType ]
	);

	const viewParams = useMemo(
		() => getViewParams( config, screen, taxonomies, search ),
		[ config, screen, taxonomies, search ]
	);
	const { view, isModified, updateView, resetToDefault } = useView( {
		...viewParams,
		onChangeQueryParams: ( { page = 1, search: term } ) =>
			navigate( {
				to: '/edit.php',
				search: {
					post_type: search.post_type,
					post_status: search.post_status,
					author: search.author,
					view: search.view,
					s: term || undefined,
					paged: page > 1 ? String( page ) : undefined,
				} as ListSearch,
				// Typing a search is one step back, not one for each letter.
				replace: term !== ( search.s ?? '' ),
			} ),
	} );

	// Closes the post without an ID.
	const openPost = useCallback(
		( edit?: string, options?: { replace: boolean } ) =>
			void navigate( {
				to: '/edit.php',
				search: { ...search, edit } as ListSearch,
				...options,
			} ),
		[ navigate, search ]
	);

	const query = useMemo(
		() => getListQuery( view, viewParams.defaultView, screen, taxonomies ),
		[ view, viewParams, screen, taxonomies ]
	);
	// No column is the one that the list is sorted by then.
	const shownView = isSortedByRelevance( view, viewParams.defaultView )
		? { ...view, sort: undefined }
		: view;
	const {
		records: posts,
		totalItems,
		totalPages,
		isResolving,
		hasResolved,
		status,
	} = useEntityRecordsWithPermissions( 'postType', postType, query );

	const columnTaxonomies = useMemo(
		() => getColumnTaxonomies( taxonomies ),
		[ taxonomies ]
	);
	const { names: termNames, hasNames } = useTermNames(
		screen,
		posts,
		columnTaxonomies
	);
	const isLoading = isResolving || ! hasResolved || ! hasNames;

	const showsPluginColumn = screen.columns.some( ( { id } ) =>
		view.fields?.includes( id )
	);
	const rows = usePluginRows(
		screen,
		posts,
		screen.hasRowActions || showsPluginColumn
	);

	const activeSlug = getActiveSlug( search, viewList );
	useEffect( () => setSelection( [] ), [ activeSlug ] );
	const trashCount =
		viewList.find( ( { slug } ) => slug === 'trash' )?.count ?? 0;
	const showsAllStatuses = ! viewList.some(
		( entry ) => entry.slug === activeSlug && getStatus( entry )
	);
	const postFields: Field< Post >[] = usePostFields( { postType } );
	const fields = useMemo(
		() =>
			[
				...( postFields.some( ( { id } ) => id === 'title' )
					? []
					: [ noTitleField ] ),
				...postFields
					.map( isolateField )
					.filter( ( { id } ) => id !== 'status' || showsAllStatuses )
					// The tabs filter by status.
					.map( ( field ) =>
						field.id === 'status'
							? { ...field, filterBy: false as const }
							: field
					),
				...getTaxonomyFields(
					columnTaxonomies,
					termNames,
					screen.filters
				),
				...getPluginFields( screen.columns, rows ),
			]
				.map( ( field ) =>
					field.id === 'date' ? { ...field, render: PostDate } : field
				)
				.filter( ( { id } ) => ! screen.removed.columns.includes( id ) )
				.map( ( field ) =>
					// Only the date has an index in the database.
					screen.isLarge && field.id !== 'date'
						? { ...field, enableSorting: false }
						: field
				),
		[
			postFields,
			showsAllStatuses,
			columnTaxonomies,
			termNames,
			screen,
			rows,
		]
	);

	// The tabs come with the number of posts in each.
	const refreshCounts = useCallback(
		() =>
			void invalidateResolution( 'getViewConfig', [
				'postType',
				postType,
			] ),
		[ invalidateResolution, postType ]
	);
	const postActions: Action< Post >[] = usePostActions( {
		postType,
		context: 'list',
		onActionPerformed: () => {
			refreshCounts();
			setSelection( [] );
		},
	} );
	const pluginActions = usePluginActions( screen, rows );
	const quickEdit = useMemo(
		(): Action< Post > => ( {
			id: 'quick-edit',
			label: ( items ) => {
				if ( items.length > 1 ) {
					return __( 'Bulk edit' );
				}
				return screen.usesForm ? __( 'Edit' ) : __( 'Quick edit' );
			},
			icon: drawerRight,
			isPrimary: true,
			supportsBulk: true,
			isEligible: ( item ) => ! isTrashed( item ),
			callback: ( items ) => {
				if ( screen.usesForm && items.length === 1 ) {
					openPost( getItemId( items[ 0 ] ) );
				} else {
					setQuickEditIds( items.map( getItemId ) );
				}
			},
		} ),
		[ screen.usesForm, openPost ]
	);
	const actions = useMemo(
		(): Action< Post >[] => [
			...getListActions(
				[
					...( screen.hasQuickEdit ? [ quickEdit ] : [] ),
					...postActions,
				],
				screen,
				rows
			),
			...pluginActions,
		],
		[ quickEdit, postActions, pluginActions, screen, rows ]
	);
	const { items: headerActions, modal: headerModal } = useHeaderActions(
		usePostActions( { postType, context: 'page-header' } )
	);
	const isSmallScreen = useViewportMatch( 'medium', '<' );
	const headerButtons = isSmallScreen
		? []
		: headerActions.filter( ( { isPrimary } ) => isPrimary );
	const headerMenuItems = headerActions.filter(
		( action ) => ! headerButtons.includes( action )
	);

	useCommand( {
		name: 'core/classic-post-list',
		label: __( 'Switch to the classic list' ),
		icon: listView,
		callback: () => window.location.assign( screen.classicUrl ),
	} );

	// The drawer puts the title first. The featured image needs the media library,
	// whose scripts are not on this screen.
	const quickEditForm = useMemo(
		() =>
			config.form && {
				...config.form,
				fields: ( config.form.fields ?? [] ).filter(
					( field ) =>
						! [ 'title', 'featured_media' ].includes(
							typeof field === 'string' ? field : field.id
						)
				),
			},
		[ config.form ]
	);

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
			href: addQueryArgs( 'edit.php', {
				...getEntrySearch( entry, viewList, postType, screen.userId ),
			} ),
		} ) );
	const pluginLinks = screen.views.map( ( { label, url } ) => ( {
		label,
		href: url,
	} ) );

	// The links lead to the page of the post, for a new tab for example.
	const getLinkHandler = ( id: string ) =>
		screen.usesForm
			? ( event: MouseEvent ) => {
					if (
						event.metaKey ||
						event.ctrlKey ||
						event.shiftKey ||
						event.altKey
					) {
						return;
					}
					event.preventDefault();
					openPost( id );
				}
			: undefined;

	return (
		<Page
			className={ styles.page }
			title={ postTypeObject?.labels?.name }
			navigation={ {
				items: [ ...links, ...pluginLinks ],
				currentHref: links.find( ( { slug } ) => slug === activeSlug )
					?.href,
				ariaLabel: postTypeObject?.labels?.filter_items_list,
			} }
			components={ { link: ViewLink } }
			actions={
				<>
					{ activeSlug === 'trash' && trashCount > 0 && (
						<EmptyTrash screen={ screen } count={ trashCount } />
					) }
					{ headerButtons.map(
						( { id, label, disabled, onClick } ) => (
							<WCButton
								key={ id }
								variant="secondary"
								size="compact"
								disabled={ disabled }
								accessibleWhenDisabled
								onClick={ onClick }
							>
								{ label }
							</WCButton>
						)
					) }
					{ canCreate && (
						<WCButton
							variant="primary"
							size="compact"
							href={ screen.newUrl }
							onClick={ getLinkHandler( 'new' ) }
						>
							{ postTypeObject?.labels?.add_new_item }
						</WCButton>
					) }
					<DropdownMenu
						icon={ moreVertical }
						label={ __( 'Options' ) }
						toggleProps={ { size: 'compact' } }
					>
						{ ( { onClose } ) => (
							<>
								{ headerMenuItems.length > 0 && (
									<MenuGroup>
										{ headerMenuItems.map(
											( {
												id,
												label,
												disabled,
												onClick,
											} ) => (
												<MenuItem
													key={ id }
													disabled={ disabled }
													onClick={ () => {
														onClose();
														onClick();
													} }
												>
													{ label }
												</MenuItem>
											)
										) }
									</MenuGroup>
								) }
								<MenuGroup>
									<MenuItem
										href={ screen.classicUrl }
										info={
											screen.hasFilters
												? __(
														'Has the filters that your plugins add.'
													)
												: undefined
										}
									>
										{ __( 'Switch to the classic list' ) }
									</MenuItem>
								</MenuGroup>
							</>
						) }
					</DropdownMenu>
				</>
			}
		>
			<AdminNotices notices={ notices } />
			<DataViews
				data={ posts }
				fields={ fields }
				view={ shownView }
				onChangeView={ ( newView ) =>
					updateView( {
						...newView,
						sort: newView.sort ?? view.sort,
					} )
				}
				actions={ actions }
				isLoading={ isLoading }
				paginationInfo={ { totalItems, totalPages } }
				defaultLayouts={ viewParams.defaultLayouts }
				getItemId={ getItemId }
				getItemLevel={ getItemLevel }
				selection={ selection }
				onChangeSelection={ setSelection }
				onReset={ isModified ? resetToDefault : false }
				isItemClickable={ ( item ) => ! isTrashed( item ) }
				renderItemLink={ ( { item, ...props } ) => (
					<a
						{ ...props }
						href={ addQueryArgs( 'post.php', {
							post: item.id,
							action: 'edit',
						} ) }
						onClick={ getLinkHandler( getItemId( item ) ) }
					>
						{ props.children }
					</a>
				) }
				empty={
					status === 'ERROR'
						? __(
								'The list didn’t load. Reload the page, or switch to the classic list.'
							)
						: postTypeObject?.labels?.not_found
				}
			/>
			{ headerModal }
			{ quickEditForm && (
				<QuickEditDrawer
					postType={ postType }
					postIds={ quickEditIds }
					form={ quickEditForm }
					isListLoading={ isLoading }
					onClose={ () => setQuickEditIds( [] ) }
					onSave={ refreshCounts }
				/>
			) }
			{ screen.usesForm && (
				<PostDrawer
					postType={ postType }
					postId={ search.edit }
					onOpenPost={ openPost }
					onSave={ refreshCounts }
				/>
			) }
		</Page>
	);
}

function Stage() {
	const { adminScreen }: { adminScreen: AdminScreen } =
		useLoaderData( ROUTE );
	return (
		<PostList
			key={ adminScreen.data.postType }
			screen={ adminScreen.data }
			notices={ adminScreen.notices }
		/>
	);
}

export const stage = Stage;
