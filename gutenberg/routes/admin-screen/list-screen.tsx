'use client';

import {
	DataViews,
	type Field,
	type View,
	type ViewTable,
} from '@wordpress/dataviews';
import { useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminPanel,
	AdminScreen,
	getItemCount,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { useListActions } from './list-actions';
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
			render: ( { item } ) =>
				item.image ? (
					<img
						className="admin-app__image"
						src={ item.image }
						alt=""
						loading="lazy"
					/>
				) : null,
		},
		...list.columns.map( ( { id, label, orderby } ): Field< Row > => ( {
			id,
			label,
			enableSorting: !! orderby,
			filterBy: false,
			getValue: ( { item } ) => item.cells[ id ],
			render: ( { item } ) => (
				<div
					className={ `admin-app__plugin-html admin-app__cell column-${ id }` }
					suppressHydrationWarning
					dangerouslySetInnerHTML={ {
						__html: item.cells[ id ] ?? '',
					} }
				/>
			),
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
	const actions = useListActions( list, submit );
	const fields = useMemo( () => getFields( list ), [ list ] );
	const side = useRef< HTMLDivElement >( null );
	useForms( side, screen, submit );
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

	// Another page starts at the top, and the element that scrolls stays the same.
	const page = list.args.paged;
	useLayoutEffect( () => {
		document
			.querySelector( '#wp-admin-app .dataviews-layout__container' )
			?.scrollTo( 0, 0 );
	}, [ page ] );

	return (
		<AdminScreen
			admin={ admin }
			navigation={ getNavigation( screen ) }
			count={
				list.totalItems
					? ( list.countLabel ??
						getItemCount( list.rows.length, list.totalItems ) )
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
				<DataViews
					data={ list.rows }
					fields={ fields }
					view={ view }
					onChangeView={ onChangeView }
					actions={ actions }
					isLoading={ isNavigating }
					paginationInfo={ list }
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
						<a { ...props } href={ item.href ?? undefined }>
							{ props.children }
						</a>
					) }
					empty={ list.empty }
					config={ {
						perPageSizes: list.perPage
							? Array.from(
									new Set( [ ...PAGE_SIZES, list.perPage ] )
								).sort( ( a, b ) => a - b )
							: [ Math.max( list.rows.length, 1 ) ],
					} }
				/>
			</div>
		</AdminScreen>
	);
}
