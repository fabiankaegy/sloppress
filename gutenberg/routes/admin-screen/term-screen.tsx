import { Button as WCButton } from '@wordpress/components';
import { useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus } from '@wordpress/icons';
import type {
	Field,
	SupportedLayouts,
	View,
	ViewTable,
} from '@wordpress/dataviews';
import {
	AdminPanel,
	AdminScreen,
	canShowAgain,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { AdminList, getItemCount } from '@wordpress/routes-admin-app/list';
import { useListAndDetail } from '../admin-post-list/use-list-and-detail';
import { getView, getViewUrl } from './list-view';
import { ServerContent } from './server-content';
import type { List, Row, Screen } from './types';
import { getTermId, useTermList } from './use-term-list';

const LAYOUTS: SupportedLayouts = { list: {}, table: {} };

const NO_ROWS: Row[] = [];

const getItemId = ( { id, href }: Row ) => getTermId( href ) ?? id;

const getText = ( html = '' ) => html.replace( /<[^>]*>/g, '' ).trim();

/**
 * Returns the fields of the narrow list: the name, and how many posts have the term.
 *
 * @param list The list of `edit-tags.php`.
 */
const getFields = ( list?: List ): Field< Row >[] => [
	{
		id: 'title',
		label: list?.titleLabel ?? __( 'Name' ),
		enableHiding: false,
		enableSorting: !! list?.titleOrderby,
		filterBy: false,
		getValue: ( { item } ) => item.title,
		render: ( { item } ) => (
			<span className="admin-app__title-text" dir="auto">
				{ item.level > 0 && `${ '— '.repeat( item.level ) }` }
				{ item.title }
			</span>
		),
	},
	...( list?.columns ?? [] )
		.filter( ( { id } ) => id === 'posts' )
		.map( ( { id, label, orderby } ): Field< Row > => ( {
			id,
			label,
			enableSorting: !! orderby,
			filterBy: false,
			getValue: ( { item } ) => {
				const count = getText( item.cells[ id ] );
				const unit = list!.units?.[ id ]?.[ count === '1' ? 0 : 1 ];
				return unit ? `${ count } ${ unit }` : count;
			},
		} ) ),
];

/**
 * The form of a term, next to the list of all of them. Without room for both, there is only the form.
 *
 * The form is a screen of its own, with the scripts that plugins have for it. The list stays when
 * another one opens.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function TermScreen( { screen }: { screen: Screen } ) {
	const admin = useAdminScreen( screen );
	const { navigate, isNavigating } = admin;
	const parent = screen.parent!;
	const { terms, isLoading, load } = useTermList( screen );
	const list = terms?.list;
	const rows = list?.rows ?? NO_ROWS;
	const fields = useMemo( () => getFields( list ), [ list ] );

	const getListView = ( from?: List ) => ( {
		...( from ? getView( from ) : { page: 1, perPage: 20 } ),
		type: 'list' as const,
		titleField: 'title',
		mediaField: undefined,
		showLevels: undefined,
		fields: [ 'posts' ],
		layout: {},
	} );
	// The controls show a change at once, and the rows follow.
	const [ view, setView ] = useState< View >( () => getListView( list ) );
	const [ lastList, setLastList ] = useState( list );
	if ( list !== lastList ) {
		setLastList( list );
		setView( getListView( list ) );
	}

	const termId = screen.args.tag_ID;
	const [ nextId, setNextId ] = useState( termId );
	/** Whether the focus belongs to the list, although a script of WordPress moves it into the form. */
	const isFocusInListRef = useRef( false );
	const open = ( row?: Row, isFocusInList = true ) => {
		isFocusInListRef.current = isFocusInList;
		if ( row?.href && getItemId( row ) !== termId ) {
			setNextId( getItemId( row ) );
			navigate( row.href );
		}
		return !! row?.href;
	};
	const split = useListAndDetail( {
		isDetailOpen: true,
		isLoading: isNavigating,
		getUrl: ( index ) => rows[ index ]?.href ?? parent.url,
		onIntent: () => {},
		onMove: ( index ) =>
			// Every key would load the page when the script of a plugin needs that. The Enter key still opens it.
			! canShowAgain() || open( rows[ index ] ),
		onEnter: ( index ) => open( rows[ index ], false ),
	} );

	const onChangeView = ( changed: View ) => {
		if ( ! terms ) {
			return;
		}
		const table = getView( terms.list );
		// The server knows the columns by the names of the table.
		const getUrl = ( { sort, ...rest }: View ) =>
			getViewUrl( terms.file, terms.list, table, {
				...rest,
				type: 'table',
				sort: sort && {
					...sort,
					field:
						sort.field === 'title' ? table.titleField! : sort.field,
				},
			} as ViewTable );
		const url = getUrl( changed );
		if ( changed.type !== 'list' ) {
			navigate( url );
			return;
		}
		setView( changed );
		if ( url !== getUrl( view ) ) {
			load( url );
		}
	};

	const total = list?.totalItems ?? 0;
	return (
		<AdminScreen
			admin={ admin }
			start={
				<AdminPanel
					title={ parent.label }
					badges={
						total > 0 && (
							<span className="admin-app__count">
								{ getItemCount(
									rows.length,
									total,
									list?.itemWords
								) }
							</span>
						)
					}
					actions={
						terms?.addLabel && (
							<WCButton
								variant="primary"
								size="compact"
								icon={ plus }
								href={ parent.url }
							>
								{ terms.addLabel }
							</WCButton>
						)
					}
					width="list"
					isOpen={ false }
					onClose={ () => {} }
				>
					<div { ...split.list } className="admin-app__terms">
						<AdminList
							data={ rows }
							fields={ fields }
							view={ view }
							onChangeView={ onChangeView }
							isLoading={ isLoading }
							paginationInfo={ {
								totalItems: total,
								totalPages: list?.totalPages ?? 1,
							} }
							defaultLayouts={ LAYOUTS }
							getItemId={ getItemId }
							selection={ [ isNavigating ? nextId : termId ] }
							onChangeSelection={ ( [ id ] ) =>
								void open(
									rows.find(
										( row ) => getItemId( row ) === id
									)
								)
							}
							searchLabel={ list?.searchLabel ?? undefined }
							itemWords={ list?.itemWords }
							emptyTitle={ list?.empty }
							config={ {
								perPageSizes: [
									list?.perPage ?? Math.max( rows.length, 1 ),
								],
							} }
						/>
					</div>
				</AdminPanel>
			}
		>
			<div
				{ ...split.detail }
				className="admin-app__term"
				onPointerDown={ () => {
					isFocusInListRef.current = false;
				} }
				onFocus={ ( { relatedTarget } ) => {
					if ( isFocusInListRef.current ) {
						isFocusInListRef.current = false;
						( relatedTarget as HTMLElement | null )?.focus();
					}
				} }
			>
				<ServerContent
					key={ termId }
					screen={ screen }
					admin={ admin }
				/>
			</div>
		</AdminScreen>
	);
}
