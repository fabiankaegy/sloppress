'use client';

import {
	DataViews,
	type Field,
	type View,
	type ViewTable,
} from '@wordpress/dataviews';
import {
	createContext,
	useContext,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { brush, plugins as pluginIcon } from '@wordpress/icons';
import {
	AdminPanel,
	AdminScreen,
	getItemCount,
	useAdminScreen,
	useOptimisticList,
	openLink,
} from '@wordpress/routes-admin-app';
import { Icon, Switch } from '@wordpress/ui';
import {
	runListAction,
	useListActions,
	type ListActionsContext,
} from './list-actions';
import { getTabName } from './list-changes';
import { getView, getViewUrl } from './list-view';
import { ServerHtml } from './server-html';
import { getNavigation } from './tabs';
import type { List, Row, Screen } from './types';
import { useForms } from './use-forms';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

const getItemId = ( { id }: Row ) => id;
const getItemLevel = ( { level }: Row ) => level;
const PAGE_SIZES = [ 10, 20, 50, 100 ];

interface ListContext {
	list: List;
	isNavigating: boolean;
	/** Runs a row action. */
	run: ( id: string, item: Row ) => void;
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
	const { isOn, action } = item.switch!;
	if ( isClicked && ! isNavigating ) {
		// The answer is here, or a script asks something first.
		setIsClicked( false );
	}
	return (
		<span className="admin-app__switch">
			<Switch
				// It moves right away, and back when the request fails.
				checked={ isOn !== isClicked }
				disabled={ isClicked || ! action }
				aria-label={ sprintf(
					/* translators: %s: The name of a plugin or a theme. */
					__( '%s is active' ),
					item.title
				) }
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

function getFields( list: List ): Field< Row >[] {
	return [
		{
			id: list.titleField,
			label: list.titleLabel,
			enableSorting: !! list.titleOrderby,
			enableHiding: false,
			filterBy: false,
			getValue: ( { item } ) => item.title,
			render: ( { item } ) =>
				item.detail ? (
					<span className="admin-app__title">
						<span>{ item.title }</span>
						<span className="admin-app__title-detail">
							{ item.detail }
						</span>
					</span>
				) : (
					<>{ item.title }</>
				),
		},
		{
			id: 'image',
			label: __( 'Image' ),
			enableSorting: false,
			filterBy: false,
			render: ( { item } ) => {
				if ( item.switch ) {
					return <ItemSwitch item={ item } />;
				}
				return item.image ? (
					<img
						className="admin-app__image"
						src={ item.image }
						alt=""
						loading="lazy"
					/>
				) : null;
			},
		},
		...list.columns.map( ( { id, label, orderby } ): Field< Row > => ( {
			id,
			label,
			enableSorting: !! orderby,
			filterBy: false,
			getValue: ( { item } ) => item.cells[ id ],
			render: ( { item } ) => <Cell item={ item } column={ id } />,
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
	const { navigate, submit, isNavigating } = admin;
	const [ selection, setSelection ] = useState< string[] >( [] );
	const [ { rows, total, counts, isChanged }, showChange ] =
		useOptimisticList(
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
	const actionsContext = useMemo(
		(): ListActionsContext => ( {
			screen,
			list,
			rows,
			submit,
			showChange,
		} ),
		[ screen, list, rows, submit, showChange ]
	);
	const actions = useListActions( actionsContext );
	const fields = useMemo( () => getFields( list ), [ list ] );
	const side = useRef< HTMLDivElement >( null );
	useForms( side, screen, admin );
	const [ isFormOpen, setIsFormOpen ] = useState( false );

	// The controls show a change at once, and the rows follow.
	const [ view, setView ] = useState( () => getView( list ) );
	const [ lastList, setLastList ] = useState( list );
	if ( list !== lastList ) {
		setLastList( list );
		setView( getView( list ) );
		setSelection( [] );
		// It has added something.
		setIsFormOpen( false );
	}

	const onChangeView = ( changed: View ) => {
		const newView = {
			...changed,
			sort: changed.sort ?? view.sort,
		} as ViewTable;
		setView( newView );
		if ( newView.fields?.join() !== view.fields?.join() ) {
			saveColumns( list, newView.fields ?? [] );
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
		run: ( id: string, item: Row ) => {
			const action = list.actions.find( ( other ) => other.id === id );
			if ( action ) {
				void runListAction( actionsContext, action, [ item ] );
			}
		},
	};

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
							{
								id: 'open-form',
								label: screen.htmlTitle,
								opensPanel: true,
								onClick: () => setIsFormOpen( true ),
							},
						]
					: []
			}
			panels={
				! list.isKept &&
				screen.html && (
					<AdminPanel
						title={ screen.htmlTitle || screen.title }
						hasHeader={ !! screen.htmlTitle }
						width="details"
						hasPadding
						isOpen={ isFormOpen }
						onClose={ () => setIsFormOpen( false ) }
					>
						<div ref={ side } className="admin-app__side">
							<ServerHtml html={ screen.html } />
						</div>
					</AdminPanel>
				)
			}
		>
			<div className="admin-app__list">
				<Context.Provider value={ context }>
					<DataViews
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
						defaultLayouts={ { table: {} } }
						getItemId={ getItemId }
						getItemLevel={ getItemLevel }
						search={ list.hasSearch }
						searchLabel={ list.searchLabel ?? undefined }
						selection={ selection }
						onChangeSelection={ setSelection }
						isItemClickable={ ( { href, isLinked } ) =>
							!! href && isLinked !== false
						}
						renderItemLink={ ( { item, ...props } ) => (
							<a
								{ ...props }
								href={ item.href ?? undefined }
								onClick={ ( { nativeEvent } ) =>
									openLink( nativeEvent )
								}
							>
								{ props.children }
							</a>
						) }
						empty={ list.empty }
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
				{ list.isKept && screen.html && (
					<div ref={ side } hidden>
						<ServerHtml html={ screen.html } />
					</div>
				) }
			</div>
		</AdminScreen>
	);
}
