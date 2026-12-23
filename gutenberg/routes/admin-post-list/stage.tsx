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
import { useDispatch, useSelect } from '@wordpress/data';
import { useCallback, useEffect, useMemo, useState } from '@wordpress/element';
import { privateApis as editorPrivateApis } from '@wordpress/editor';
import { __, sprintf } from '@wordpress/i18n';
import type { ComponentProps } from 'react';
import { drawerRight, moreVertical } from '@wordpress/icons';
import { addQueryArgs } from '@wordpress/url';
import { unlock } from '@wordpress/routes-lock-unlock';
import { QuickEditModal } from '../post-list/quick-edit-modal';
// The styles of the quick edit modal.
import '../post-list/style.scss';
import {
	getActiveSlug,
	getColumnTaxonomies,
	getEntrySearch,
	getListQuery,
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
import type { ScreenData } from './screen-data';
import styles from './style.module.css';
import { getTaxonomyFields, useTermNames } from './taxonomy-fields';

const { useLoaderData } = unlock( routePrivateApis );
const { useEntityRecordsWithPermissions } = unlock( coreDataPrivateApis );
const { usePostActions, usePostFields } = unlock( editorPrivateApis );

const ROUTE = { from: '/edit.php' } as const;

const getItemId = ( item: Post ) => String( item.id );
const getItemLevel = ( item: Post ) =>
	( item as { level?: number } ).level ?? 0;
const isTrashed = ( item: Post ) => ( item.status as string ) === 'trash';

/**
 * Keeps the parts of the page that depend on the post type like they are after a
 * page load. Scripts and styles of plugins read them.
 *
 * @param postType The post type.
 */
function useScreenGlobals( postType: string ) {
	useEffect( () => {
		const { classList } = document.body;
		classList.remove( `post-type-${ window.typenow }` );
		classList.add( `post-type-${ postType }` );
		window.typenow = postType;
		window.pagenow = `edit-${ postType }`;
	}, [ postType ] );
}

function ViewLink( { href, ...props }: ComponentProps< 'a' > ) {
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

function PostList( { screen }: { screen: ScreenData } ) {
	const { postType } = screen;
	const search: ListSearch = useSearch( ROUTE );
	const navigate = useNavigate();
	const { invalidateResolution } = useDispatch( coreStore );
	const [ selection, setSelection ] = useState< string[] >( [] );
	const [ quickEditIds, setQuickEditIds ] = useState< string[] >( [] );
	useScreenGlobals( postType );

	// The route loader has resolved all of these.
	const config = useViewConfig( { kind: 'postType', name: postType } );
	const viewList = config.view_list;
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
					s: term || undefined,
					paged: page > 1 ? String( page ) : undefined,
				} as ListSearch,
				// Typing a search is one step back, not one for each letter.
				replace: term !== ( search.s ?? '' ),
			} ),
	} );

	const query = useMemo(
		() =>
			getListQuery( view, viewParams.defaultView, postType, taxonomies ),
		[ view, viewParams, postType, taxonomies ]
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
	const showsAllStatuses = activeSlug === 'all' || activeSlug === 'mine';
	const postFields: Field< Post >[] = usePostFields( { postType } );
	const fields = useMemo(
		() => [
			...postFields
				.filter( ( { id } ) => id !== 'status' || showsAllStatuses )
				// The tabs filter by status.
				.map( ( field ) =>
					field.id === 'status'
						? { ...field, filterBy: false as const }
						: field
				),
			...getTaxonomyFields( columnTaxonomies, termNames ),
			...getPluginFields( screen.columns, rows ),
		],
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
	const actions = useMemo(
		(): Action< Post >[] => [
			{
				id: 'quick-edit',
				label: ( items ) =>
					items.length > 1 ? __( 'Bulk edit' ) : __( 'Quick edit' ),
				icon: drawerRight,
				isPrimary: true,
				supportsBulk: true,
				isEligible: ( item ) => ! isTrashed( item ),
				callback: ( items ) =>
					setQuickEditIds( items.map( getItemId ) ),
			},
			// The others are in the menu, to leave the space to the columns.
			...postActions.map( ( action ) => ( {
				...action,
				isPrimary: false,
			} ) ),
			...pluginActions,
		],
		[ postActions, pluginActions ]
	);

	// The title comes first, like in the classic quick edit. The editor shows it
	// elsewhere, so its form does not have it. The featured image needs the media
	// library, whose scripts are not on this screen.
	const quickEditForm = useMemo(
		() =>
			config.form && {
				...config.form,
				fields: [
					{
						id: 'title',
						layout: {
							type: 'regular' as const,
							labelPosition: 'top' as const,
						},
					},
					...( config.form.fields ?? [] ).filter(
						( field ) =>
							! [ 'title', 'featured_media' ].includes(
								typeof field === 'string' ? field : field.id
							)
					),
				],
			},
		[ config.form ]
	);

	// Like in the classic list, a view without posts has no link.
	const links = ( viewList ?? [] )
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
				...getEntrySearch( entry, postType, screen.userId ),
			} ),
		} ) );

	return (
		<Page
			className={ styles.page }
			title={ postTypeObject?.labels?.name }
			navigation={ {
				items: links,
				currentHref: links.find( ( { slug } ) => slug === activeSlug )
					?.href,
				ariaLabel: postTypeObject?.labels?.filter_items_list,
			} }
			components={ { link: ViewLink } }
			actions={
				<>
					{ canCreate && (
						<WCButton
							variant="primary"
							size="compact"
							href={ screen.newUrl }
						>
							{ postTypeObject?.labels?.add_new_item }
						</WCButton>
					) }
					<DropdownMenu
						icon={ moreVertical }
						label={ __( 'Options' ) }
						toggleProps={ { size: 'compact' } }
					>
						{ () => (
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
						) }
					</DropdownMenu>
				</>
			}
		>
			<AdminNotices notices={ screen.notices } />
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
				isLoading={ isResolving || ! hasResolved || ! hasNames }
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
			{ quickEditIds.length > 0 && (
				<QuickEditModal
					postType={ postType }
					postId={ quickEditIds }
					closeModal={ () => setQuickEditIds( [] ) }
					onSave={ refreshCounts }
					quickEditForm={ quickEditForm }
				/>
			) }
		</Page>
	);
}

function Stage() {
	const { screen }: { screen: ScreenData } = useLoaderData( ROUTE );

	// The URL is already the one of the screen, so a page load opens it with
	// everything its plugins need.
	useEffect( () => {
		if ( screen.needsPageLoad ) {
			window.location.reload();
		}
	}, [ screen ] );

	return screen.needsPageLoad ? null : (
		<PostList key={ screen.postType } screen={ screen } />
	);
}

export const stage = Stage;
