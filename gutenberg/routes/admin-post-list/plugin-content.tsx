import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { addQueryArgs } from '@wordpress/url';
import type { Action, Field } from '@wordpress/dataviews';
import type { Post } from '@wordpress/core-data';
import styles from './style.module.css';
import { fetchRows, type Row, type ScreenData } from './screen-data';

type Rows = Record< string, Row >;

let lastNotices: HTMLElement | undefined;

/**
 * Shows the admin notices of the screen. They keep their elements, so the scripts
 * that listen to them still work.
 *
 * @param props
 * @param props.notices The element that holds the notices.
 */
export function AdminNotices( { notices }: { notices: HTMLElement } ) {
	const ref = useRef< HTMLDivElement >( null );
	useEffect( () => {
		ref.current?.append( notices );
		// `common.js` adds the dismiss buttons.
		( window as any )
			.jQuery?.( document )
			.trigger( 'wp-updates-notice-added' );

		// A message about an action, such as "1 post moved to the Trash", does
		// not come back with its screen.
		if ( lastNotices !== notices ) {
			lastNotices?.querySelector( '#message' )?.remove();
			lastNotices = notices;
		}
		return () => notices.remove();
	}, [ notices ] );
	return <div ref={ ref } className={ styles.notices } />;
}

/**
 * Returns what plugins add to the posts on the screen.
 *
 * The first posts come with each version of the screen. The others are requested
 * when they show, and again after a change.
 *
 * @param screen    The data of the screen.
 * @param posts     The posts on the screen.
 * @param isEnabled Whether the list shows anything from plugins.
 * @return The rows, keyed by post ID.
 */
export function usePluginRows(
	screen: ScreenData,
	posts: Post[],
	isEnabled: boolean
): Rows {
	const [ rows, setRows ] = useState< Rows >( screen.rows );
	// The version of each post that the rows are for.
	const versionsRef = useRef< Record< string, string > >( {} );

	useEffect( () => {
		versionsRef.current = {};
		setRows( ( old ) => ( { ...old, ...screen.rows } ) );
	}, [ screen ] );

	useEffect( () => {
		if ( ! isEnabled ) {
			return;
		}
		const ids: number[] = [];
		for ( const { id, modified, status } of posts ) {
			const version = `${ modified }-${ status }`;
			const isFromPage = ! versionsRef.current[ id ] && screen.rows[ id ];
			if ( ! isFromPage && versionsRef.current[ id ] !== version ) {
				ids.push( id );
			}
			versionsRef.current[ id ] = version;
		}
		if ( ids.length ) {
			fetchRows( screen.postType, ids ).then(
				( newRows ) => setRows( ( old ) => ( { ...old, ...newRows } ) ),
				() => {
					ids.forEach( ( id ) => delete versionsRef.current[ id ] );
				}
			);
		}
	}, [ screen, posts, isEnabled ] );

	return rows;
}

/**
 * Returns the fields for the columns of plugins.
 *
 * @param columns The columns.
 * @param rows    What plugins add to the posts.
 * @return The fields.
 */
export function getPluginFields(
	columns: ScreenData[ 'columns' ],
	rows: Rows
): Field< Post >[] {
	return columns.map( ( { id, label } ) => ( {
		id,
		label,
		enableSorting: false,
		filterBy: false,
		render: ( { item } ) => (
			// The markup that the classic list prints in the same cell.
			<div
				className={ `column-${ id }` }
				dangerouslySetInnerHTML={ {
					__html: rows[ item.id ]?.cells[ id ] ?? '',
				} }
			/>
		),
	} ) );
}

function getText( html: string ) {
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	return template.content.textContent?.trim() ?? '';
}

/**
 * Clicks the link or the button of a row action, as if it was in the page. That
 * also runs the scripts that listen to it.
 *
 * @param html The markup of the row action.
 */
function clickRowAction( html: string ) {
	const container = document.createElement( 'div' );
	container.className = 'row-actions';
	container.hidden = true;
	container.innerHTML = html;
	document.getElementById( 'wpbody-content' )?.append( container );
	container.querySelector< HTMLElement >( 'a, button' )?.click();
	container.remove();
}

/**
 * Returns the row actions and the bulk actions of plugins.
 *
 * @param screen The data of the screen.
 * @param rows   What plugins add to the posts.
 * @return The actions.
 */
export function usePluginActions(
	screen: ScreenData,
	rows: Rows
): Action< Post >[] {
	return useMemo( () => {
		const names = new Set(
			Object.values( rows ).flatMap( ( { actions } ) =>
				Object.keys( actions )
			)
		);
		const rowActions = Array.from( names, ( name ): Action< Post > => ( {
			id: `row-${ name }`,
			label: ( [ item ] ) =>
				getText( rows[ item?.id ]?.actions[ name ] ?? '' ) || name,
			isEligible: ( item ) => !! rows[ item.id ]?.actions[ name ],
			callback: ( [ item ] ) =>
				clickRowAction( rows[ item.id ].actions[ name ] ),
		} ) );

		// WordPress runs these on the server, and comes back with a notice.
		const bulkActions = screen.bulkActions.map(
			( { id, label } ): Action< Post > => ( {
				id: `bulk-${ id }`,
				label,
				supportsBulk: true,
				callback: ( items ) => {
					window.location.assign(
						addQueryArgs( screen.bulkUrl, {
							action: id,
							post: items.map( ( item ) => item.id ),
						} )
					);
				},
			} )
		);
		return [ ...rowActions, ...bulkActions ];
	}, [ screen, rows ] );
}
