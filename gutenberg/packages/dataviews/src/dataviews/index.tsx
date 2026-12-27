import clsx from 'clsx';
import {
	useContext,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import { Stack, useEnableWpCompatOverlaySlot } from '@wordpress/ui';
import deprecated from '@wordpress/deprecated';
import DataViewsContext from '../components/dataviews-context';
import { VIEW_LAYOUTS } from '../components/dataviews-layouts';
import {
	Filters,
	FilterSentence,
	FiltersToggled,
	useFilters,
	FiltersToggle,
} from '../components/dataviews-filters';
import DataViewsLayout from '../components/dataviews-layout';
import { hasAPossibleBulkAction } from '../components/dataviews-bulk-actions';
import DataViewsFooter from '../components/dataviews-footer';
import DataViewsSearch from '../components/dataviews-search';
import { DataViewsPagination } from '../components/dataviews-pagination';
import DataViewsViewConfig, {
	DataviewsViewConfigDropdown,
	ViewTypeMenu,
} from '../components/dataviews-view-config';
import normalizeFields from '../field-types';
import useContainerWidth from '../hooks/use-container-width';
import useData from '../hooks/use-data';
import { useInfiniteScroll } from '../hooks/use-infinite-scroll';
import usePageClamp from '../hooks/use-page-clamp';
import { RenderItemLinkContext } from '../components/dataviews-layouts/utils/item-click-wrapper';
import useStableArray from '../hooks/use-stable-array';
import type { SupportedLayouts, DataViewsProps, ItemWithId } from '../types';
import type { SelectionOrUpdater } from '../types/private';

const defaultGetItemId = ( item: ItemWithId ) => item.id;
const defaultIsItemClickable = () => true;
const EMPTY_ARRAY: any[] = [];
const DEFAULT_LAYOUTS: SupportedLayouts = { table: {}, grid: {}, list: {} };
const DEFAULT_CONFIG = { perPageSizes: [ 10, 20, 50, 100 ] };

const dataViewsLayouts = VIEW_LAYOUTS.filter(
	( viewLayout ) => ! viewLayout.isPicker
);

type DefaultUIProps = Pick<
	DataViewsProps< any >,
	'header' | 'search' | 'searchLabel' | 'sentence'
>;

function DefaultUI( {
	header,
	search = true,
	searchLabel = undefined,
	sentence,
}: DefaultUIProps ) {
	const { view } = useContext( DataViewsContext );
	const isInfiniteScroll = view.infiniteScrollEnabled;
	return (
		<>
			<Stack
				direction="row"
				align="top"
				justify="space-between"
				className={ clsx( 'dataviews__view-actions', {
					'dataviews__view-actions--infinite-scroll':
						isInfiniteScroll,
				} ) }
				gap="xs"
			>
				<Stack
					direction="row"
					justify="start"
					gap="sm"
					className="dataviews__search"
				>
					{ search && <DataViewsSearch label={ searchLabel } /> }
					{ ! sentence && <FiltersToggle /> }
				</Stack>
				<Stack direction="row" gap="xs" style={ { flexShrink: 0 } }>
					<DataViewsViewConfig />
					{ header }
				</Stack>
			</Stack>
			{ sentence ? (
				<FilterSentence { ...sentence } />
			) : (
				<FiltersToggled className="dataviews-filters__container" />
			) }
			<DataViewsLayout />
			<DataViewsFooter />
		</>
	);
}

function DataViews< Item >( {
	view,
	onChangeView,
	fields,
	search = true,
	searchLabel = undefined,
	actions = EMPTY_ARRAY,
	data,
	getItemId = defaultGetItemId,
	getItemLevel,
	isLoading = false,
	paginationInfo,
	defaultLayouts: defaultLayoutsProperty = DEFAULT_LAYOUTS,
	selection: selectionProperty,
	onChangeSelection,
	onClickItem,
	renderItemLink,
	isItemClickable = defaultIsItemClickable,
	header,
	children,
	config = DEFAULT_CONFIG,
	empty,
	onReset,
	getAllItems,
	sentence,
}: DataViewsProps< Item > ) {
	useEnableWpCompatOverlaySlot();
	const [ selectionState, setSelectionState ] = useState< string[] >( [] );
	const isUncontrolled =
		selectionProperty === undefined || onChangeSelection === undefined;
	const selection = isUncontrolled ? selectionState : selectionProperty;

	// useData handles both infinite scroll and standard pagination paths,
	// preserving previous data while loading and tracking initial load state.
	const {
		data: displayData,
		paginationInfo: displayPaginationInfo,
		hasInitiallyLoaded,
		setVisibleEntries,
	} = useData( {
		view,
		data: data as any,
		getItemId: getItemId as any,
		isLoading,
		selection,
		paginationInfo,
	} ) as {
		data: ( Item & { position?: number } )[];
		paginationInfo: { totalItems: number; totalPages: number };
		hasInitiallyLoaded: boolean;
		setVisibleEntries?: React.Dispatch< React.SetStateAction< number[] > >;
	};
	const stableOnClickItem = useEvent( onClickItem );
	const _onClickItem = onClickItem ? stableOnClickItem : undefined;
	// Only says that there is one. The links get it from `RenderItemLinkContext`.
	const stableRenderItemLink = useEvent( renderItemLink );
	const _renderItemLink = renderItemLink ? stableRenderItemLink : undefined;
	const stableActions = useStableArray( actions );
	const containerRef = useRef< HTMLDivElement >( null );
	const [ containerWidth, resizeObserverRef ] = useContainerWidth();
	const [ openedFilter, setOpenedFilter ] = useState< string | null >( null );
	const _fields = useMemo( () => normalizeFields( fields ), [ fields ] );
	const [ allItems, setAllItems ] = useState< Item[] >();
	// When infinite scroll is enabled, don't filter selection by current data
	// because items may be scrolled out of view but still selected.
	const _selection = useMemo( () => {
		if ( view.infiniteScrollEnabled ) {
			return selection;
		}
		const ids = new Set(
			[ ...data, ...( allItems ?? [] ) ].map( ( item ) =>
				getItemId( item )
			)
		);
		const selectionInData = selection.filter( ( id ) => ids.has( id ) );
		// Keep the identity of the selection when nothing was filtered out.
		return selectionInData.length === selection.length
			? selection
			: selectionInData;
	}, [ selection, data, allItems, getItemId, view.infiniteScrollEnabled ] );
	const setSelectionWithChange = useEvent( ( value: SelectionOrUpdater ) => {
		const newValue =
			typeof value === 'function' ? value( _selection ) : value;
		if ( isUncontrolled ) {
			setSelectionState( newValue );
		}
		if ( onChangeSelection ) {
			onChangeSelection( newValue );
		}
	} );

	// All items that match are selected until nothing is, or until others match.
	const matchKey = JSON.stringify( [ view.search, view.filters ] );
	const showAllItems = useEvent( ( items: Item[], key: string ) => {
		if ( key === matchKey && _selection.length ) {
			setAllItems( items );
			setSelectionWithChange( items.map( getItemId ) );
		}
	} );
	const selectAllItems = useEvent( async () => {
		const items = ( await getAllItems?.() ) ?? [];
		showAllItems(
			items.filter( ( item ) => hasAPossibleBulkAction( actions, item ) ),
			matchKey
		);
	} );
	useEffect( () => {
		if ( ! selection.length ) {
			setAllItems( undefined );
		}
	}, [ selection ] );
	const lastMatchKeyRef = useRef( matchKey );
	useEffect( () => {
		if ( lastMatchKeyRef.current !== matchKey ) {
			lastMatchKeyRef.current = matchKey;
			if ( allItems ) {
				setSelectionWithChange( [] );
			}
		}
	}, [ matchKey, allItems, setSelectionWithChange ] );
	const hasAllItems = !! getAllItems;

	const filters = useFilters( _fields, view );
	const hasPrimaryOrLockedFilters = useMemo(
		() =>
			( filters || [] ).some(
				( filter ) => filter.isPrimary || filter.isLocked
			),
		[ filters ]
	);
	const [ isShowingFilter, setIsShowingFilter ] = useState< boolean >(
		hasPrimaryOrLockedFilters
	);

	const { intersectionObserver } = useInfiniteScroll( {
		view,
		onChangeView,
		isLoading,
		paginationInfo,
		containerRef,
		setVisibleEntries,
	} );

	usePageClamp( {
		view,
		onChangeView,
		isLoading,
		totalPages: paginationInfo.totalPages,
	} );

	useEffect( () => {
		if ( hasPrimaryOrLockedFilters && ! isShowingFilter ) {
			setIsShowingFilter( true );
		}
	}, [ hasPrimaryOrLockedFilters, isShowingFilter ] );

	// Filter out DataViewsPicker layouts and normalize `true` to `{}`.
	const defaultLayouts = useMemo(
		() =>
			Object.fromEntries(
				Object.entries( defaultLayoutsProperty )
					.filter( ( [ layoutType ] ) => {
						return dataViewsLayouts.some(
							( viewLayout ) => viewLayout.type === layoutType
						);
					} )
					.map( ( [ key, value ] ) => [
						key,
						value === true ? {} : value,
					] )
			),
		[ defaultLayoutsProperty ]
	);

	// Consumers commonly pass a new `paginationInfo` object on every render.
	const { totalItems, totalPages } = displayPaginationInfo;
	const contextPaginationInfo = useMemo(
		() => ( { totalItems, totalPages } ),
		[ totalItems, totalPages ]
	);

	const contextValue = useMemo(
		() => ( {
			view,
			onChangeView,
			fields: _fields,
			actions: stableActions,
			data: displayData,
			isLoading,
			paginationInfo: contextPaginationInfo,
			selection: _selection,
			onChangeSelection: setSelectionWithChange,
			openedFilter,
			setOpenedFilter,
			getItemId,
			getItemLevel,
			isItemClickable,
			onClickItem: _onClickItem,
			renderItemLink: _renderItemLink,
			containerWidth,
			containerRef,
			resizeObserverRef,
			defaultLayouts,
			filters,
			isShowingFilter,
			setIsShowingFilter,
			config,
			empty,
			hasInitiallyLoaded,
			onReset,
			intersectionObserver,
			allItems,
			selectAllItems: hasAllItems ? selectAllItems : undefined,
		} ),
		[
			view,
			onChangeView,
			_fields,
			stableActions,
			displayData,
			isLoading,
			contextPaginationInfo,
			_selection,
			setSelectionWithChange,
			openedFilter,
			getItemId,
			getItemLevel,
			isItemClickable,
			_onClickItem,
			_renderItemLink,
			containerWidth,
			resizeObserverRef,
			defaultLayouts,
			filters,
			isShowingFilter,
			config,
			empty,
			hasInitiallyLoaded,
			onReset,
			intersectionObserver,
			allItems,
			hasAllItems,
			selectAllItems,
		]
	);

	if ( ! defaultLayouts[ view.type ] ) {
		return null;
	}

	return (
		<RenderItemLinkContext.Provider value={ renderItemLink }>
			<DataViewsContext.Provider value={ contextValue }>
				<div className="dataviews-wrapper">
					{ children ?? (
						<DefaultUI
							header={ header }
							search={ search }
							searchLabel={ searchLabel }
							sentence={ sentence }
						/>
					) }
				</div>
			</DataViewsContext.Provider>
		</RenderItemLinkContext.Provider>
	);
}

/**
 * `DataViews` renders a dataset using configurable layouts (table, grid, list)
 * with built-in search, filtering, sorting, pagination, and actions. Use it to
 * display and manage a collection of records.
 */
// Populate the DataViews sub components
const DataViewsSubComponents = DataViews as typeof DataViews & {
	BulkActionToolbar: () => React.JSX.Element;
	Filters: typeof Filters;
	FiltersToggle: typeof FiltersToggle;
	FiltersToggled: typeof FiltersToggled;
	Layout: typeof DataViewsLayout;
	LayoutSwitcher: typeof ViewTypeMenu;
	Pagination: typeof DataViewsPagination;
	Search: typeof DataViewsSearch;
	ViewConfig: typeof DataviewsViewConfigDropdown;
	Footer: typeof DataViewsFooter;
};

DataViewsSubComponents.BulkActionToolbar =
	function DeprecatedBulkActionToolbar() {
		deprecated( 'DataViews.BulkActionToolbar', {
			hint: 'Remove this component from your composition. Built-in table and grid layouts render bulk actions automatically.',
		} );
		return <></>;
	};
DataViewsSubComponents.Filters = Filters;
DataViewsSubComponents.FiltersToggled = FiltersToggled;
DataViewsSubComponents.FiltersToggle = FiltersToggle;
DataViewsSubComponents.Layout = DataViewsLayout;
DataViewsSubComponents.LayoutSwitcher = ViewTypeMenu;
DataViewsSubComponents.Pagination = DataViewsPagination;
DataViewsSubComponents.Search = DataViewsSearch;
DataViewsSubComponents.ViewConfig = DataviewsViewConfigDropdown;
DataViewsSubComponents.Footer = DataViewsFooter;

export default DataViewsSubComponents;
