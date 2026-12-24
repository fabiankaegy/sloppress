import { Page } from '@wordpress/admin-ui';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	DataViews,
	type Action,
	type Field,
	type View,
} from '@wordpress/dataviews';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { store as preferencesStore } from '@wordpress/preferences';
import { useNavigate } from '@wordpress/route';
import { getActions, useRun } from './actions';
import { DomContent, getText } from './dom';
import { EmptyButton } from './empty-button';
import { FormModal, getForms } from './form-modal';
import {
	AdminNotices,
	getNavigation,
	getTitle as getScreenTitle,
	getTitleActions,
	HeaderActions,
} from './header';
import { getListConfig, type ListConfig } from './list-config';
import type { ListTable, Row } from './list-table';
import { getFormId } from './parse-form';
import styles from './style.module.css';
import type { AdminScreen } from './types';
import { getArgsFromView, getViewFromArgs, parseUrl } from './url';

type TableView = Extract< View, { type: 'table' } >;

const getItemId = ( { id }: Row ) => id;

function getTitle( row: Row, column: string ) {
	const cell = row.cells[ column ];
	return getText( cell?.querySelector( 'strong' ) ) || getText( cell );
}

function getFields(
	table: ListTable,
	config: ListConfig,
	extraFields: Field< Row >[]
): Field< Row >[] {
	const extraIds = extraFields.map( ( { id } ) => id );
	return [
		...table.columns
			.filter(
				( { id } ) =>
					! extraIds.includes( id ) && ! config.merged?.includes( id )
			)
			.map( ( { id, label, orderby, isPrimary } ) => ( {
				id,
				label,
				enableSorting: !! orderby,
				filterBy: false as const,
				getValue: ( { item }: { item: Row } ) =>
					getText( item.cells[ id ] ),
				render: ( { item }: { item: Row } ) => {
					if ( isPrimary ) {
						return <>{ getTitle( item, id ) }</>;
					}
					return item.cells[ id ] ? (
						<DomContent element={ item.cells[ id ] } />
					) : null;
				},
				...config.fields?.[ id ],
			} ) ),
		...extraFields,
		...table.filters.map( ( { name, label, elements } ) => ( {
			id: name,
			label: config.filterLabels?.[ name ] ?? label,
			elements,
			enableSorting: false,
			enableHiding: false,
			filterBy: { operators: [ 'is' as const ] },
		} ) ),
	];
}

/**
 * Saves the columns that the user hides, for this list and the classic one.
 *
 * @param table   The list table.
 * @param visible The IDs of the columns that show.
 */
function saveColumns( table: ListTable, visible: string[] ) {
	for ( const { id } of table.columns ) {
		const checkbox = document.querySelector< HTMLInputElement >(
			`#adv-settings [id="${ id }-hide"]`
		);
		if ( checkbox && checkbox.checked !== visible.includes( id ) ) {
			// `common.js` listens to it.
			checkbox.click();
		}
	}
}

/**
 * Shows the list table of a screen as DataViews.
 *
 * The URL has the search, the filters, the order and the page, with the same
 * arguments as in the classic list, and the server returns the rows for them.
 *
 * @param props
 * @param props.screen The screen.
 * @param props.table  The list table.
 */
export function ListScreen( {
	screen,
	table,
}: {
	screen: AdminScreen;
	table: ListTable;
} ) {
	const config = getListConfig( screen );
	const navigate = useNavigate();
	const { path, args } = useMemo( () => parseUrl( screen.name ), [ screen ] );

	const preferenceKey = `admin-${ screen.data.file.replace( '.php', '' ) }`;
	const saved = useSelect(
		( select ) =>
			select( preferencesStore ).get( 'core/views', preferenceKey ) as
				Partial< TableView > | undefined,
		[ preferenceKey ]
	);
	const { set } = useDispatch( preferencesStore );

	const extraFields = useMemo(
		() => config.getExtraFields?.( table, screen ) ?? [],
		[ config, table, screen ]
	);
	const urlView = useMemo( (): TableView => {
		const primary = table.columns.find( ( { isPrimary } ) => isPrimary );
		const titleField = config.view?.titleField ?? primary?.id;
		const special = [
			...( config.merged ?? [] ),
			titleField,
			config.view?.descriptionField,
		];
		const hasMedia = extraFields.some(
			( { id } ) => id === config.view?.mediaField
		);
		const visible = [
			...( config.extraColumns ?? [] ),
			...table.columns
				.filter(
					( { id, isHidden } ) =>
						! isHidden && ! special.includes( id )
				)
				.map( ( { id } ) => id ),
		];
		const order = saved?.fields ?? config.order ?? [];
		const position = ( id: string ) =>
			order.includes( id ) ? order.indexOf( id ) : order.length;
		return {
			type: 'table',
			titleField,
			...config.view,
			...( ! hasMedia && { mediaField: undefined } ),
			layout: {
				...( config.view as TableView | undefined )?.layout,
				...saved?.layout,
				styles: {
					...Object.fromEntries(
						table.columns
							.filter( ( { isNumber } ) => isNumber )
							.map( ( { id } ) => [ id, { align: 'end' } ] )
					),
					...( config.view as TableView | undefined )?.layout?.styles,
					...saved?.layout?.styles,
				},
			},
			fields: visible.sort( ( a, b ) => position( a ) - position( b ) ),
			...getViewFromArgs( table, args ),
		} as TableView;
	}, [ table, config, args, saved, extraFields ] );

	// The view changes right away, and the rows once they are here.
	const [ pending, setPending ] = useState< {
		screen: AdminScreen;
		view: TableView;
	} >();
	const isPending = pending?.screen === screen;
	// A filter that has no value yet is not in the URL.
	const [ draft, setDraft ] = useState< {
		screen: AdminScreen;
		filters: View[ 'filters' ];
	} >();
	const view = useMemo( () => {
		if ( isPending ) {
			return pending.view;
		}
		return draft?.screen === screen
			? { ...urlView, filters: draft.filters }
			: urlView;
	}, [ isPending, pending, draft, screen, urlView ] );
	const [ selection, setSelection ] = useState< string[] >( [] );
	useEffect( () => setSelection( [] ), [ screen ] );

	const { run, isBusy } = useRun();
	const forms = useMemo( () => getForms( screen ), [ screen ] );
	const fields = useMemo(
		() => getFields( table, config, extraFields ),
		[ table, config, extraFields ]
	);
	const actions = useMemo(
		(): Action< Row >[] => [
			...getActions( table, screen, config.actions, run ),
			...( config.getExtraActions?.( table, screen ) ?? [] ),
		],
		// `run` only uses functions that stay the same.
		// eslint-disable-next-line react-hooks/exhaustive-deps
		[ table, screen, config ]
	);

	const onChangeView = ( changed: View ) => {
		const newView = {
			...changed,
			sort: changed.sort ?? view.sort,
		} as TableView;
		const { layout, fields: visible = [] } = newView;
		if (
			layout !== view.layout ||
			visible.join() !== view.fields?.join()
		) {
			saveColumns( table, visible );
			void set( 'core/views', preferenceKey, {
				layout,
				fields: visible,
			} );
			table.columns.forEach( ( column ) => {
				if ( view.fields?.includes( column.id ) ) {
					column.isHidden = ! visible.includes( column.id );
				} else if ( visible.includes( column.id ) ) {
					column.isHidden = false;
				}
			} );
		}
		if ( newView.perPage !== view.perPage ) {
			const form =
				document.querySelector< HTMLFormElement >( '#adv-settings' );
			if ( form ) {
				const body = new FormData( form );
				body.set(
					'wp_screen_options[value]',
					String( newView.perPage )
				);
				setPending( { screen, view: { ...newView, page: 1 } } );
				void run( () =>
					screen.submit( window.location.href, {
						method: 'POST',
						body,
					} )
				);
				return;
			}
		}
		const newArgs = getArgsFromView( table, args, view, newView );
		if (
			new URLSearchParams( newArgs ).toString() !==
			new URLSearchParams( args ).toString()
		) {
			setPending( { screen, view: newView } );
			void navigate( {
				to: path,
				search: newArgs as any,
				// Typing a search is one step back, not one for each letter.
				replace: newView.search !== view.search,
			} );
		} else if ( newView.filters !== view.filters ) {
			setDraft( { screen, filters: newView.filters } );
		}
	};

	const views =
		table.views.length > 1
			? {
					items: table.views.map( ( { label, href } ) => ( {
						label,
						href,
					} ) ),
					currentHref: table.views.find(
						( { isCurrent } ) => isCurrent
					)?.href,
				}
			: undefined;
	// The list can be one of the parts of something, such as the users of a site.
	const navigation = getNavigation( screen );

	return (
		<Page
			className={ styles.page }
			title={ getScreenTitle( screen ) }
			navigation={ navigation ?? views }
			actions={
				<HeaderActions
					screen={ screen }
					actions={ getTitleActions( screen.content ) }
					hasPrimary={ ! forms.length }
				>
					<EmptyButton screen={ screen } table={ table } />
					{ forms.map( ( form, index ) => (
						<FormModal
							key={ getFormId( form ) }
							form={ form }
							screen={ screen }
							isPrimary={ index === 0 }
						/>
					) ) }
				</HeaderActions>
			}
		>
			<AdminNotices notices={ screen.notices } />
			{ navigation && views && (
				<nav
					className={ styles.views }
					aria-label={ __( 'Filter the list' ) }
				>
					{ views.items.map( ( { label, href } ) => (
						<a
							key={ href }
							href={ href }
							aria-current={
								href === views.currentHref ? 'page' : undefined
							}
						>
							{ label }
						</a>
					) ) }
				</nav>
			) }
			<DataViews
				data={ table.rows }
				fields={ fields }
				view={ view }
				onChangeView={ onChangeView }
				actions={ actions }
				isLoading={ isPending || isBusy }
				paginationInfo={ {
					totalItems: table.totalItems,
					totalPages: table.totalPages,
				} }
				defaultLayouts={ { table: {} } }
				getItemId={ getItemId }
				search={ table.hasSearch }
				selection={ selection }
				onChangeSelection={ setSelection }
				isItemClickable={ ( { href } ) => !! href }
				renderItemLink={ ( { item, ...props } ) => (
					<a
						{ ...props }
						href={ item.href }
						// DataViews keeps the click from the app, which opens links.
						onClick={ ( event ) =>
							screen.openLink( event.nativeEvent )
						}
					>
						{ props.children }
					</a>
				) }
				empty={ table.emptyMessage }
				config={
					table.perPage
						? {
								perPageSizes: Array.from(
									new Set( [
										10,
										20,
										50,
										100,
										table.perPage,
									] )
								).sort( ( a, b ) => a - b ),
							}
						: { perPageSizes: [ Math.max( table.rows.length, 1 ) ] }
				}
			/>
		</Page>
	);
}
