'use client';

import {
	type Action,
	type DataViewRenderFieldProps,
	type Field,
	type SupportedLayouts,
	type View,
	type ViewGrid,
	type ViewTable,
} from '@wordpress/dataviews';
import {
	createContext,
	useCallback,
	useContext,
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { brush, plugins as pluginIcon } from '@wordpress/icons';
import {
	ActionCommands,
	AdminPanel,
	AdminScreen,
	getItemCount,
	movePanels,
	useAdminScreen,
	useOptimisticList,
	openLink,
	type AdminScreenState,
	type HeaderAction,
} from '@wordpress/routes-admin-app';
import {
	AdminList,
	type AdminListProps,
} from '@wordpress/routes-admin-app/list';
import { Badge, Icon, Switch } from '@wordpress/ui';
import type { ComponentProps, ReactNode } from 'react';
import {
	getBulkRequest,
	runListAction,
	useListActions,
	type ChangedList,
} from './list-actions';
import { ConfirmDialog } from './confirm-dialog';
import { PluginLinks } from './directory/plugin-links';
import { PatternFileInput } from './import-pattern';
import { getEmptyText, getQuestion } from './questions';
import { getTabName } from './list-changes';
import { getView, getViewUrl } from './list-view';
import { QuickEditPanel } from './quick-edit-panel';
import { ServerHtml } from './server-html';
import { RowHandle } from './sorting/row-handle';
import { useRowOrder, type RowOrder } from './sorting/use-row-order';
import { getNavigation } from './tabs';
import type { List, Row, Screen } from './types';
import { useForms } from './use-forms';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';
import './directory/style.css';
import './network/style.css';
import './quick-edit.css';
import './sorting/style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

const getItemId = ( { id }: Row ) => id;
const getItemLevel = ( { level }: Row ) => level;
const PAGE_SIZES = [ 10, 20, 50, 100 ];

/** What people look for in each list. On a phone, these columns are below the title. */
const PHONE_COLUMNS: Record< string, string[] > = {
	'edit-comments.php': [ 'comment', 'status' ],
	'edit-tags.php': [ 'posts' ],
	'edit.php': [ 'status', 'date' ],
	'erase-personal-data.php': [ 'status', 'next_steps' ],
	'export-personal-data.php': [ 'status', 'next_steps' ],
	'link-manager.php': [ 'url', 'categories' ],
	'network/site-themes.php': [ 'description' ],
	'network/site-users.php': [ 'role' ],
	'network/sites.php': [ 'status', 'lastupdated' ],
	'network/themes.php': [ 'description' ],
	'network/users.php': [ 'status', 'blogs' ],
	'plugins.php': [ 'description' ],
	'network/plugins.php': [ 'description' ],
	'upload.php': [ 'date' ],
	'users.php': [ 'role' ],
};

/**
 * Whether a column has something to say about a row on a phone.
 *
 * @param row        The row.
 * @param row.cells
 * @param row.states
 * @param column     The name of the column.
 * @param file       The name of the file of the screen.
 */
function hasPhoneValue(
	{ cells, states }: Row,
	column: string,
	file: string
): boolean {
	const html = cells[ column ] ?? '';
	if ( column === 'status' && states?.length ) {
		return true;
	}
	if ( column === 'status' && file === 'edit-comments.php' ) {
		// Most comments are approved.
		return html.includes( 'admin-app__badge' );
	}
	if ( column === 'description' ) {
		// Such as an update. What a plugin does is on the wider screens.
		return html.includes( 'admin-app__row-notes' );
	}
	// WordPress has a dash for nothing.
	return /^\s*[^\s—–]/.test( html.replace( /<[^>]*>/g, '' ) );
}

/** How the states of a row look, by their name. */
const STATE_INTENTS: Record<
	string,
	ComponentProps< typeof Badge >[ 'intent' ]
> = {
	archived: 'draft',
	deleted: 'high',
	main: 'informational',
	spam: 'medium',
	super: 'informational',
};

interface ListContext {
	list: List;
	isNavigating: boolean;
	/** Runs a row action. */
	run: ( id: string, item: Row ) => void;
	/** For a list whose rows the user can move. */
	order?: RowOrder;
}

const Context = createContext< ListContext >( null! );

/**
 * The switch that turns a plugin or a theme on and off, and its image.
 *
 * @param props
 * @param props.item The row.
 */
function ItemSwitch( { item }: { item: Row } ) {
	const { list, isNavigating, run } = useContext( Context );
	const [ isClicked, setIsClicked ] = useState( false );
	const isPlugin = list.itemType === 'plugin';
	const label = isPlugin
		? /* translators: %s: The name of a plugin. */
			__( '%s is active' )
		: /* translators: %s: The name of a theme. */
			__( '%s is enabled' );
	const { isOn, action } = item.switch!;
	if ( isClicked && ! isNavigating ) {
		// The answer is here, or a script asks something first.
		setIsClicked( false );
	}
	const ref = useRef< HTMLSpanElement >( null );
	useEffect( () => {
		const element = ref.current;
		if ( ! isClicked ) {
			return undefined;
		}
		return () => {
			// Nothing in the list can have the focus while it waits for the server.
			const { activeElement, body } = document;
			if ( activeElement === body ) {
				element?.focus( { preventScroll: true } );
			}
		};
	}, [ isClicked ] );
	return (
		<span className="admin-app__switch">
			<Switch
				ref={ ref }
				// It moves right away, and back when the request fails.
				checked={ isOn !== isClicked }
				disabled={ isClicked || ! action }
				aria-label={ sprintf( label, item.title ) }
				onCheckedChange={ () => {
					setIsClicked( true );
					run( action!, item );
				} }
			/>
			<span className={ `admin-app__icon is-${ list.itemType }` }>
				{ item.image ? (
					<img src={ item.image } alt="" loading="lazy" />
				) : (
					<Icon icon={ isPlugin ? pluginIcon : brush } />
				) }
			</span>
		</span>
	);
}

/**
 * A cell with the markup of the classic table.
 *
 * @param props
 * @param props.item   The row.
 * @param props.column The name of the column.
 */
function Cell( { item, column }: { item: Row; column: string } ) {
	const { run } = useContext( Context );
	return (
		// eslint-disable-next-line jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions -- For the controls in it.
		<div
			className={ `admin-app__plugin-html admin-app__cell column-${ column }` }
			suppressHydrationWarning
			onClick={ ( event ) => {
				const id = ( event.target as Element ).closest< HTMLElement >(
					'[data-admin-app-control]'
				)?.dataset.adminAppControl;
				if ( id ) {
					event.preventDefault();
					run( id, item );
				}
			} }
			dangerouslySetInnerHTML={ { __html: item.cells[ column ] ?? '' } }
		/>
	);
}

/**
 * The status of a row, with what is special about it.
 *
 * @param props
 * @param props.states Such as "Archived".
 */
function States( { states }: { states: NonNullable< Row[ 'states' ] > } ) {
	return (
		<span className="admin-app__states">
			{ states.map( ( { id, label } ) => (
				<Badge key={ id } intent={ STATE_INTENTS[ id ] ?? 'none' }>
					{ label }
				</Badge>
			) ) }
		</span>
	);
}

type CellProps = DataViewRenderFieldProps< Row >;

/*
 * What `getFields()` renders. These are not functions inside of it, because React would take
 * them for other components after each answer of the server, and replace all cells. A switch
 * loses the focus then.
 */

export function TitleCell( { item }: CellProps ) {
	return item.detail ? (
		<span className="admin-app__title">
			<span className="admin-app__phone-title" dir="auto">
				{ item.title }
			</span>
			<span className="admin-app__title-detail">{ item.detail }</span>
		</span>
	) : (
		<span className="admin-app__title-text" dir="auto">
			{ item.title }
		</span>
	);
}

function ImageCell( { item }: CellProps ) {
	return item.switch ? <ItemSwitch item={ item } /> : <Media item={ item } />;
}

function ColumnCell( { item, field: { id } }: CellProps ) {
	return id === 'status' && item.states?.length ? (
		<States states={ item.states } />
	) : (
		<Cell item={ item } column={ id } />
	);
}

/**
 * What is next to the title of a row: its image, and the handle that moves it.
 *
 * @param props
 * @param props.item The row.
 */
function Media( { item }: { item: Row } ) {
	const { order } = useContext( Context );
	const image = item.image && (
		<img
			className="admin-app__image"
			src={ item.image }
			alt=""
			loading="lazy"
		/>
	);
	return order ? (
		<span className="admin-app__sortable">
			<RowHandle item={ item } order={ order } />
			{ image }
		</span>
	) : (
		image || null
	);
}

/**
 * Returns the fields of a list: the title, the image, the columns and the filters.
 *
 * @param list The list.
 */
export function getFields( list: List ): Field< Row >[] {
	return [
		{
			id: list.titleField,
			label: list.titleLabel,
			enableSorting: !! list.titleOrderby,
			enableHiding: false,
			filterBy: false,
			getValue: ( { item } ) => item.title,
			render: TitleCell,
		},
		{
			id: 'image',
			label: __( 'Image' ),
			enableSorting: false,
			filterBy: false,
			render: ImageCell,
		},
		...list.columns.map( ( { id, label, orderby } ): Field< Row > => ( {
			id,
			label,
			enableSorting: !! orderby,
			filterBy: false,
			getValue: ( { item } ) => item.cells[ id ],
			render: ColumnCell,
		} ) ),
		...list.filters.map( ( { name, label, elements } ): Field< Row > => ( {
			id: name,
			label,
			elements,
			enableSorting: false,
			enableHiding: false,
			filterBy: { operators: [ 'is' ] },
		} ) ),
	];
}

/**
 * Saves the columns that the user hides, for this list and the classic one.
 *
 * @param list    The list.
 * @param visible The IDs of the columns that show.
 */
function saveColumns( list: List, visible: string[] ) {
	for ( const { id } of list.columns ) {
		const checkbox = document.querySelector< HTMLInputElement >(
			`#adv-settings [id="${ CSS.escape( id ) }-hide"]`
		);
		if ( checkbox && checkbox.checked !== visible.includes( id ) ) {
			// `common.js` listens to it.
			checkbox.click();
		}
	}
}

/**
 * The list table of a screen. The server renders it from the one that the classic
 * file prints, and the URL has the same arguments.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.list   The list.
 */
export function ListScreen( { screen, list }: { screen: Screen; list: List } ) {
	const admin = useAdminScreen( screen );
	const changedList = useChangedList( screen, list, admin.submit );
	const actions = useListActions( changedList );
	const fields = useMemo( () => getFields( list ), [ list ] );
	const [ isEmptying, setIsEmptying ] = useState( false );
	const importRef = useRef< HTMLInputElement >( null );
	const { emptyAll, canImport } = list;
	const headerActions: HeaderAction[] = [
		...( emptyAll && list.form
			? [
					{
						id: 'empty-all',
						label: emptyAll,
						isPrimary: true,
						onClick: () => setIsEmptying( true ),
					},
				]
			: [] ),
		...( canImport
			? [
					{
						id: 'import',
						label: __( 'Import from JSON' ),
						onClick: () => importRef.current?.click(),
					},
				]
			: [] ),
	];
	return (
		<ListContent
			admin={ admin }
			changedList={ changedList }
			actions={ actions }
			fields={ fields }
			headerActions={ headerActions }
		>
			{ canImport && (
				<PatternFileInput
					submit={ admin.submit }
					inputRef={ importRef }
				/>
			) }
			{ isEmptying && emptyAll && (
				<ConfirmDialog
					title={ getQuestion( emptyAll ) }
					label={ emptyAll }
					isDestructive
					text={ getEmptyText( list.totalItems, list.itemWords ) }
					onClose={ () => setIsEmptying( false ) }
					onConfirm={ () =>
						void admin.submit( ( send ) =>
							send(
								...getBulkRequest( list, [], {
									delete_all: '1',
								} )
							)
						)
					}
				/>
			) }
		</ListContent>
	);
}

/**
 * Returns a list with the changes that the server has not made yet, and what its actions need.
 *
 * @param screen The data of the screen.
 * @param list   The list.
 * @param submit Sends requests.
 */
export function useChangedList(
	screen: Screen,
	list: List,
	submit: AdminScreenState[ 'submit' ]
): ChangedList {
	const [ state, showChange ] = useOptimisticList(
		useMemo(
			() => ( {
				rows: list.rows,
				total: list.totalItems,
				counts: Object.fromEntries(
					screen.tabs.map( ( { href, count } ) => [
						getTabName( href ),
						count,
					] )
				),
			} ),
			[ list, screen.tabs ]
		),
		getItemId
	);
	return useMemo(
		() => ( { ...state, screen, list, submit, showChange } ),
		[ state, screen, list, submit, showChange ]
	);
}

const isItemClickable = ( { href, isLinked }: Row ) =>
	!! href && isLinked !== false;
const DEFAULT_LAYOUTS: SupportedLayouts = { table: {} };

/**
 * The content of a list. A screen with more than the list uses it by itself.
 *
 * @param props
 * @param props.admin         What `useAdminScreen()` returned.
 * @param props.changedList   What `useChangedList()` returned.
 * @param props.actions       The actions for the rows.
 * @param props.fields        The fields. See `getFields()`.
 * @param props.layouts       The layouts that the user can choose.
 * @param props.prepareView   Changes the view that the server rendered.
 * @param props.headerActions More actions for the header.
 * @param props.onOpen        Opens a row right here, instead of its screen.
 * @param props.empty         What to say when there are no items.
 * @param props.before        What is above the list.
 * @param props.panels        The panels next to the list.
 * @param props.hasDetails    Whether one of them has the width `details`, and shows from the start when there is room.
 * @param props.children      What belongs to the list, such as a dialog.
 */
export function ListContent( {
	admin,
	changedList,
	actions,
	fields,
	layouts = DEFAULT_LAYOUTS,
	prepareView = ( view ) => view,
	headerActions = [],
	onOpen,
	empty,
	before,
	panels,
	hasDetails,
	children,
}: {
	admin: AdminScreenState;
	changedList: ChangedList;
	actions: Action< Row >[];
	fields: Field< Row >[];
	layouts?: SupportedLayouts;
	prepareView?: ( view: ViewTable ) => ViewTable | ViewGrid;
	headerActions?: HeaderAction[];
	onOpen?: ( item: Row ) => void;
	empty?: Pick< AdminListProps< Row >, 'emptyTitle' | 'emptyText' >;
	before?: ReactNode;
	panels?: ReactNode;
	hasDetails?: boolean;
	children?: ReactNode;
} ) {
	const { navigate, submit, isNavigating } = admin;
	const { screen, list, total, counts, isChanged } = changedList;
	const [ rows, order ] = useRowOrder( list, changedList.rows, admin );
	const [ selection, setSelection ] = useState< string[] >( [] );
	const side = useRef< HTMLDivElement >( null );
	const hasQuickEdit = screen.file === 'edit.php';
	useForms( side, screen, admin );
	const [ isFormOpen, setIsFormOpen ] = useState( false );

	// The controls show a change at once, and the rows follow.
	const [ view, setView ] = useState( () => prepareView( getView( list ) ) );
	const [ lastScreen, setLastScreen ] = useState( screen );
	if ( screen !== lastScreen ) {
		setLastScreen( screen );
		setView( prepareView( getView( list ) ) );
		setSelection( [] );
		// It has added something.
		setIsFormOpen( false );
	}

	const onChangeView = ( changed: View ) => {
		const newView = {
			...changed,
			sort: changed.sort ?? view.sort,
		} as ViewTable | ViewGrid;
		if (
			newView.filters?.length !== view.filters?.length &&
			newView.filters?.some( ( { value } ) => ! value )
		) {
			// A new filter has no value yet, so the list is still the same.
			newView.page = view.page;
		}
		setView( newView );
		if (
			newView.type === 'table' &&
			view.type === 'table' &&
			newView.fields?.join() !== view.fields?.join()
		) {
			saveColumns( list, newView.fields ?? [] );
		}
		if ( newView.type !== view.type ) {
			// WordPress remembers it, so the screens from before are outdated.
			void submit( ( send ) =>
				send( getViewUrl( screen.file, list, view, newView ) )
			);
			return;
		}
		if ( newView.perPage !== view.perPage ) {
			void submit( ( send ) =>
				send( getViewUrl( screen.file, list, view, newView ), {
					method: 'POST',
					body: new URLSearchParams( {
						'wp_screen_options[option]': list.perPageOption ?? '',
						'wp_screen_options[value]': String( newView.perPage ),
						screenoptionnonce: list.perPageNonce ?? '',
					} ),
				} )
			);
			return;
		}
		const url = getViewUrl( screen.file, list, view, newView );
		if ( url !== getViewUrl( screen.file, list, view, view ) ) {
			navigate( url, {
				// Typing a search is one step back, not one for each letter.
				replace: newView.search !== view.search,
			} );
		}
	};

	const context = {
		list,
		isNavigating,
		order,
		run: ( id: string, item: Row ) => {
			const action = list.actions.find( ( other ) => other.id === id );
			if ( action ) {
				void runListAction( changedList, action, [ item ] );
			}
		},
	};

	const columns = view.fields;
	const phoneFields = useCallback(
		( row: Row ) =>
			(
				PHONE_COLUMNS[ screen.file ] ??
				columns?.slice( 0, 2 ) ??
				[]
			).filter( ( id ) => hasPhoneValue( row, id, screen.file ) ),
		[ screen.file, columns ]
	);
	const getPhoneUnit = useCallback(
		( { cells }: Row, column: string ) =>
			list.units?.[ column ]?.[
				cells[ column ]?.replace( /<[^>]*>/g, '' ).trim() === '1'
					? 0
					: 1
			],
		[ list.units ]
	);

	// Another page starts at the top, and the element that scrolls stays the same.
	const page = list.args.paged;
	const lastPageRef = useRef( page );
	useLayoutEffect( () => {
		// A new list is there already. The browser would have to calculate all of it right now.
		if ( page !== lastPageRef.current ) {
			lastPageRef.current = page;
			document
				.querySelector( '#wp-admin-app .dataviews-layout__container' )
				?.scrollTo( 0, 0 );
		}
	}, [ page ] );

	// What is next to the list.
	const hasForm = ! hasQuickEdit && ! list.isKept && !! screen.html;
	let sidePanel = panels;
	if ( hasQuickEdit ) {
		sidePanel = (
			<QuickEditPanel ref={ side } screen={ screen } admin={ admin } />
		);
	} else if ( hasForm ) {
		sidePanel = (
			<AdminPanel
				title={ screen.htmlTitle || screen.title }
				hasHeader={ !! screen.htmlTitle }
				width="details"
				hasPadding
				isOpen={ isFormOpen }
				onClose={ () => movePanels( () => setIsFormOpen( false ) ) }
			>
				<div ref={ side } className="admin-app__side">
					<ServerHtml html={ screen.html } />
				</div>
			</AdminPanel>
		);
	}

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen, counts ) }
			count={
				total
					? // Words such as "12 people" are from the server.
						( ( isChanged
							? list.countLabel?.replace(
									/\d(?:[\d.,\s]*\d)?/,
									total.toLocaleString()
								)
							: list.countLabel ) ??
						getItemCount( rows.length, total ) )
					: undefined
			}
			actions={
				screen.htmlTitle
					? [
							...headerActions,
							{
								id: 'open-form',
								label: screen.htmlTitle,
								opensPanel: true,
								onClick: () =>
									movePanels( () => setIsFormOpen( true ) ),
							},
						]
					: headerActions
			}
			hasDetails={ hasForm || hasDetails }
			panels={ sidePanel }
		>
			{ before }
			<div className="admin-app__list">
				<Context.Provider value={ context }>
					<AdminList
						data={ rows }
						fields={ fields }
						view={ view }
						onChangeView={ onChangeView }
						actions={ actions }
						isLoading={
							isNavigating &&
							// The next rows are on their way.
							( ! isChanged || ( ! rows.length && total > 0 ) )
						}
						paginationInfo={ {
							totalItems: total,
							totalPages: list.totalPages,
						} }
						defaultLayouts={ layouts }
						getItemId={ getItemId }
						getItemLevel={ getItemLevel }
						phoneFields={ phoneFields }
						getPhoneUnit={ getPhoneUnit }
						search={ list.hasSearch }
						searchLabel={ list.searchLabel ?? undefined }
						selection={ selection }
						onChangeSelection={ setSelection }
						isItemClickable={ isItemClickable }
						renderItemLink={ ( { item, ...props } ) =>
							order && props.className?.includes( '__media' ) ? (
								// The handle can not be in a link. The title is one.
								<div className={ props.className }>
									{ props.children }
								</div>
							) : (
								<a
									{ ...props }
									// Otherwise, only the title has a name.
									aria-label={
										view.type === 'grid' &&
										view.showTitle === false
											? item.title
											: undefined
									}
									href={ item.href ?? undefined }
									onClick={ ( event ) => {
										props.onClick?.( event );
										if (
											onOpen &&
											! (
												event.metaKey ||
												event.ctrlKey ||
												event.shiftKey
											)
										) {
											event.preventDefault();
											onOpen( item );
										} else {
											openLink( event.nativeEvent );
										}
									} }
								>
									{ props.children }
								</a>
							)
						}
						emptyTitle={ list.emptyHtml ? undefined : list.empty }
						emptyContent={
							list.emptyHtml && (
								<div
									className="admin-app__plugin-html"
									suppressHydrationWarning
									dangerouslySetInnerHTML={ {
										__html: list.emptyHtml,
									} }
								/>
							)
						}
						emptyAction={
							// A tab without items is not where they are added.
							( screen.tabs.length < 2 ||
								screen.tabs[ 0 ].isCurrent ) &&
							screen.primaryAction
						}
						noMatchLink={ list.emptyLink }
						allItems={ Math.max(
							0,
							...screen.tabs.map( ( { count } ) => count ?? 0 )
						) }
						{ ...empty }
						config={ {
							perPageSizes: list.perPage
								? Array.from(
										new Set( [
											...PAGE_SIZES,
											list.perPage,
										] )
									).sort( ( a, b ) => a - b )
								: [ Math.max( list.rows.length, 1 ) ],
						} }
					/>
				</Context.Provider>
				{ screen.parts?.table && (
					<div hidden>
						<ServerHtml name="table" html={ screen.parts.table } />
					</div>
				) }
				{ list.isKept && screen.html && ! hasQuickEdit && (
					<div ref={ side } hidden>
						<ServerHtml html={ screen.html } />
					</div>
				) }
				<ActionCommands
					actions={ actions }
					items={ rows.filter( ( { id } ) =>
						selection.includes( id )
					) }
					getTitle={ ( { title } ) => title }
				/>
				{ children }
			</div>
			<PluginLinks admin={ admin } />
		</AdminScreen>
	);
}
