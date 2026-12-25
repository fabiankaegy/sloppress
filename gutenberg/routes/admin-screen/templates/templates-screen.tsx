import { filterSortAndPaginate } from '@wordpress/dataviews';
import type { Field } from '@wordpress/dataviews';
import {
	createContext,
	useCallback,
	useContext,
	useMemo,
	useState,
} from '@wordpress/element';
import { __, _x, sprintf } from '@wordpress/i18n';
import {
	AdminScreen,
	openLink,
	refreshScreen,
	replaceAddress,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { getItemCount, AdminList } from '@wordpress/routes-admin-app/list';
import { useOptimisticState } from '@wordpress/routes-admin-app/optimistic-state';
import type { ComponentProps } from 'react';
import { ActionCommands } from '../../admin-post-list/action-commands';
import { saveView } from '../../admin-post-list/functions';
import { useRegisteredParts } from '../../admin-post-list/registered-parts';
import type { View } from '../../admin-post-list/types';
import { getNavigation } from '../tabs';
import { createTemplate, runTemplateAction, searchItems } from './functions';
import {
	getCountingMessage,
	getUsedByField,
	USED_BY,
	UsedByProvider,
	useUsedBy,
} from '../used-by';
import { NewTemplateModal } from './new-template';
import { TemplatePreview } from './preview';
import { getTemplateActions } from './template-actions';
import type { NewTemplate, Template, TemplatesData } from './types';
import { getChanges, getEditUrl, getLayers, getView, getViewUrl } from './view';

const getItemId = ( { id }: Template ) => id;

interface Change {
	action: string;
	ids: string[];
	/** The new name. */
	title?: string;
}

/**
 * Returns the templates after an action.
 *
 * @param items  The templates.
 * @param change The action. What a template has after a reset is only known by the server.
 */
function applyChange( items: Template[], change: Change ) {
	const { action, ids, title } = change;
	if ( action === 'delete-post' ) {
		return items.filter( ( { id } ) => ! ids.includes( id ) );
	}
	return items.map( ( item ) => {
		if ( ! ids.includes( item.id ) ) {
			return item;
		}
		return action === 'rename-post'
			? { ...item, title: title ?? item.title }
			: { ...item, isCustomized: false };
	} );
}

/**
 * What the cells need, apart from their template. The cells are always the same components, because
 * React replaces the cell of a new one, and each preview would load its page of the site again.
 */
const CellsContext = createContext( { isGrid: false, hasAreas: false } );

function TitleCell( { item }: { item: Template } ) {
	const { isGrid } = useContext( CellsContext );
	let state;
	if ( item.isCustomized ) {
		state = _x( 'Customized', 'template' );
	} else if (
		// The table has a column for that.
		isGrid &&
		! item.isFromTheme &&
		// The group has the name of the plugin.
		! item.group.startsWith( 'plugin:' )
	) {
		/* translators: %s: Name of the plugin or user that a template is from. */
		state = sprintf( __( 'By %s' ), item.author );
	}
	return (
		<span className="admin-post-list__title">
			<span className="admin-post-list__title-text">
				{ item.title || __( '(no title)' ) }
			</span>
			{ item.isHomepage && item.slug !== 'front-page' && (
				<span className="admin-post-list__state">
					{ __( 'Homepage' ) }
				</span>
			) }
			{ state && (
				<span className="admin-post-list__state">{ state }</span>
			) }
		</span>
	);
}

const DescriptionCell = ( { item }: { item: Template } ) =>
	item.description ? (
		<span className="admin-app__template-description">
			{ item.description }
		</span>
	) : null;

function PreviewCell( { item }: { item: Template } ) {
	const { isGrid, hasAreas } = useContext( CellsContext );
	return (
		<TemplatePreview
			item={ item }
			isContentSize={ isGrid && hasAreas }
			isCard={ isGrid }
		/>
	);
}

function getFields( { fields, items, areas, groups }: TemplatesData ) {
	const getIndex = ( groupLabel: string ) =>
		groups.findIndex( ( { label } ) => label === groupLabel );
	const all = fields.map( ( { registered, ...field } ): Field< Template > => {
		switch ( field.id ) {
			case 'title':
				return {
					...field,
					label: __( 'Name' ),
					getValue: ( { item } ) => item.title,
					render: TitleCell,
				};
			case 'description':
				return {
					...field,
					render: DescriptionCell,
				};
			case 'author':
				return {
					...field,
					elements: Array.from(
						new Set( items.map( ( { author } ) => author ) ),
						( author ) => ( { value: author, label: author } )
					),
					filterBy: { operators: [ 'is' ] },
				};
		}
		return field;
	} );
	return [
		...all,
		{
			id: 'preview',
			label: __( 'Preview' ),
			enableSorting: false,
			filterBy: false,
			render: PreviewCell,
		},
		...( groups.length
			? [
					{
						id: 'group',
						label: __( 'Group' ),
						// The label is what groups in a list show.
						getValue: ( { item }: { item: Template } ) =>
							groups.find( ( { name } ) => name === item.group )
								?.label,
						sort: ( a: string, b: string, direction: string ) =>
							( getIndex( a ) - getIndex( b ) ) *
							( direction === 'desc' ? -1 : 1 ),
						elements: groups.map( ( { label } ) => ( {
							value: label,
							label,
						} ) ),
						filterBy: { operators: [ 'isAny' ], isPrimary: true },
					},
					{
						id: 'slug',
						label: __( 'Slug' ),
						getValue: ( { item }: { item: Template } ) => item.slug,
						filterBy: false,
						enableGlobalSearch: true,
					},
				]
			: [] ),
		...( areas.length
			? [
					{
						id: 'area',
						label: __( 'Area' ),
						elements: areas.map( ( { area, label } ) => ( {
							value: area,
							label,
						} ) ),
						filterBy: { operators: [ 'is' ], isPrimary: true },
					},
				]
			: [] ),
	] as Field< Template >[];
}

/**
 * The lists of templates and template parts. A site has a few dozen at most, so all of them are
 * here, and a search or a filter needs no request.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function TemplatesScreen( { screen }: { screen: TemplatesData } ) {
	const { postType, url, labels } = screen;
	const admin = useAdminScreen( screen );
	const { change, navigate, showMessage } = admin;
	const [ view, setView ] = useState( () => getView( screen ) );
	const [ selection, setSelection ] = useState< string[] >( [] );
	// The dialog that is open, and what it copies.
	const [ dialog, setDialog ] = useState< { original?: Template } | null >(
		null
	);

	const save = ( changes: ReturnType< typeof getChanges > | null ) =>
		change(
			() => saveView( postType, changes ?? null ),
			__( 'The view could not be saved. Reload the page and try again.' )
		);
	const onChangeView = ( changed: View ) => {
		setView( changed );
		if ( getViewUrl( changed, url ) !== getViewUrl( view, url ) ) {
			replaceAddress( getViewUrl( changed, url ) );
		}
		const changes = getChanges( changed, screen );
		if (
			JSON.stringify( changes ) !==
			JSON.stringify( getChanges( view, screen ) )
		) {
			save( changes );
		}
	};

	const plugins = useRegisteredParts< Template >( {
		screen,
		onChange: () => {
			setSelection( [] );
			change( refreshScreen );
		},
		onMessage: showMessage,
	} );
	const [ items, applyAction ] = useOptimisticState(
		admin,
		screen.items,
		applyChange
	);
	const uses = useUsedBy( postType, screen.items.map( getItemId ) );
	const hasUsesFilter = view.filters?.some(
		( { field, value } ) => field === USED_BY && value
	);
	const usesToFilter = hasUsesFilter ? uses : undefined;
	const getUsedItem = useCallback(
		( { id, title }: Template ) => ( {
			type: postType,
			id,
			title: title || __( '(no title)' ),
		} ),
		[ postType ]
	);
	const fields = useMemo(
		() =>
			[
				...getFields( screen ),
				getUsedByField( getUsedItem, usesToFilter ),
			].map( ( field ) => ( {
				...field,
				...plugins.fields.find( ( { id } ) => id === field.id ),
			} ) ),
		[ screen, plugins.fields, getUsedItem, usesToFilter ]
	);
	const isGrid = view.type === 'grid';
	const hasAreas = screen.areas.length > 0;
	const cells = useMemo(
		() => ( { isGrid, hasAreas } ),
		[ isGrid, hasAreas ]
	);
	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( items, view, fields ),
		[ items, view, fields ]
	);

	const renderItemLink = ( {
		item,
		...props
	}: { item: Template } & ComponentProps< 'a' > ) => (
		<a
			{ ...props }
			href={ getEditUrl( postType, item.id ) }
			onClick={ ( { nativeEvent } ) => openLink( nativeEvent ) }
		>
			{ props.children }
		</a>
	);

	const actions = getTemplateActions(
		screen.actions,
		( action, changed, message, title ) => {
			const ids = changed.map( getItemId );
			setSelection( [] );
			applyAction( { action, ids, title }, async () => {
				const { errors } = await runTemplateAction(
					postType,
					action,
					ids,
					title
				);
				if ( errors.length ) {
					throw new RequestError( errors.join( ' ' ) );
				}
				return { message };
			} );
		},
		( original ) => setDialog( { original } ),
		( { id } ) => void navigate( getEditUrl( postType, id ) ),
		getUsedItem
	);

	const create = async (
		template: NewTemplate
	): Promise< string | undefined > => {
		let result;
		try {
			result = await createTemplate( postType, template );
		} catch ( error ) {
			return error instanceof RequestError
				? error.message
				: __( 'The action failed. Reload the page and try again.' );
		}
		if ( template.copy ) {
			setDialog( null );
			showMessage(
				sprintf(
					// translators: %s: The new template part's title e.g. 'Call to action (copy)'.
					_x( '"%s" duplicated.', 'template part' ),
					result.title
				)
			);
			return undefined;
		}
		// The dialog stays until the editor is there.
		await navigate( getEditUrl( postType, result.id ) );
		return undefined;
	};

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			count={
				paginationInfo.totalItems
					? getItemCount(
							data.length,
							paginationInfo.totalItems,
							screen.itemWords
						)
					: undefined
			}
			actions={ [
				...plugins.headerActions,
				{
					id: 'add',
					label: labels.add,
					isPrimary: true,
					variant: 'primary',
					hasPlus: true,
					onClick: () => setDialog( {} ),
				},
				...( screen.exportUrl
					? [
							{
								id: 'export',
								label: __( 'Export theme' ),
								onClick: () =>
									window.location.assign( screen.exportUrl! ),
							},
						]
					: [] ),
			] }
		>
			<CellsContext.Provider value={ cells }>
				<UsedByProvider uses={ uses }>
					<AdminList
						data={ data }
						fields={ fields }
						view={ view }
						onChangeView={ onChangeView }
						actions={ [ ...actions, ...plugins.actions ] }
						isLoading={
							admin.isNavigating || ( hasUsesFilter && ! uses )
						}
						paginationInfo={ paginationInfo }
						defaultLayouts={ getLayers( screen ).defaultLayouts }
						getItemId={ getItemId }
						selection={ selection }
						onChangeSelection={ setSelection }
						onReset={
							screen.persistedView
								? () => {
										setView( {
											...getView( {
												...screen,
												persistedView: null,
											} ),
											filters: view.filters,
											search: view.search,
										} );
										save( null );
									}
								: false
						}
						isItemClickable={ () => true }
						renderItemLink={ renderItemLink }
						searchLabel={ labels.search }
						itemWords={ screen.itemWords }
						emptyTitle={
							( hasUsesFilter && getCountingMessage( uses ) ) ||
							labels.notFound
						}
						allItems={ items.length }
					/>
					<ActionCommands
						actions={ [ ...actions, ...plugins.actions ] }
						items={ data.filter( ( item ) =>
							selection.includes( getItemId( item ) )
						) }
						getTitle={ ( { title } ) => title }
					/>
				</UsedByProvider>
			</CellsContext.Provider>
			{ dialog && (
				<NewTemplateModal
					screen={ screen }
					original={ dialog.original }
					area={
						view.filters?.find( ( { field } ) => field === 'area' )
							?.value
					}
					onClose={ () => setDialog( null ) }
					onSearch={ searchItems }
					onCreate={ create }
				/>
			) }
			{ plugins.modal }
		</AdminScreen>
	);
}
