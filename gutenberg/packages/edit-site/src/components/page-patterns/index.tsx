import { Page } from '@wordpress/admin-ui';
import { __ } from '@wordpress/i18n';
import { useCallback, useMemo, useState } from '@wordpress/element';
import { fullscreen, heart } from '@wordpress/icons';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import type { Filter, View } from '@wordpress/dataviews';
import { store as coreStore } from '@wordpress/core-data';
import type { TemplatePartArea } from '@wordpress/core-data';
import {
	privateApis as editorPrivateApis,
	store as editorStore,
} from '@wordpress/editor';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import { useView, useViewConfig } from '@wordpress/views';
import { useRegistry, useSelect } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';
import {
	PATTERN_TYPES,
	TEMPLATE_PART_POST_TYPE,
	PATTERN_DEFAULT_CATEGORY,
} from '../../utils/constants';
import usePatternSettings from './use-pattern-settings';
import { unlock } from '../../lock-unlock';
import usePatterns, { useAugmentPatternsWithPermissions } from './use-patterns';
import PatternsActions from './actions';
import { useEditPostAction } from '../dataviews-actions';
import { addToCategoryAction } from './add-to-category-action';
import { previewField } from './fields';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	getPatternName,
} from './pattern-groups';
import { optionsField, PatternOptionsContext } from './pattern-options';
import PatternPreviewModal from './pattern-preview-modal';
import { sourceField } from './pattern-source';
import type { PatternItem } from './types';
import {
	filterByUses,
	isStillCounting,
	PlacesModal,
	UsedByContext,
	usedByField,
	useUsedBy,
} from './used-by';
import usePatternCategories from '../sidebar-navigation-screen-patterns/use-pattern-categories';

const { ExperimentalBlockEditorProvider, NoPatternsFound, patternFilterRules } =
	unlock( blockEditorPrivateApis );
const { patternPreferences, usePostActions, usePostFields } =
	unlock( editorPrivateApis );
const { useLocation, useHistory } = unlock( routerPrivateApis );

const VIEW_CONFIG_FIELDS = [ 'default_view', 'default_layouts' ];

function usePagePatternsHeader( type: string, categoryId: string ) {
	const { patternCategories } = usePatternCategories();
	const templatePartAreas = useSelect(
		( select ) =>
			select( coreStore ).getCurrentTheme()
				?.default_template_part_areas || [],
		[]
	);
	let title, description, patternCategory;
	if ( type === TEMPLATE_PART_POST_TYPE ) {
		const templatePartArea = templatePartAreas.find(
			( area: TemplatePartArea ) => area.area === categoryId
		);
		title = templatePartArea?.label || __( 'All Template Parts' );
		description =
			templatePartArea?.description ||
			__( 'Includes every template part defined for any area.' );
	} else if ( type === PATTERN_TYPES.user && !! categoryId ) {
		patternCategory = patternCategories.find(
			( category ) => category.name === categoryId
		);
		title = patternCategory?.label;
		description = patternCategory?.description;
	}

	return { title, description };
}

export default function DataviewsPatterns() {
	const { path, query } = useLocation();
	const { postType = 'wp_block', categoryId: categoryIdFromURL } = query;
	const history = useHistory();
	const categoryId = categoryIdFromURL || PATTERN_DEFAULT_CATEGORY;
	const { default_view: defaultView, default_layouts: defaultLayouts } =
		useViewConfig( {
			kind: 'postType',
			name: postType,
			fields: VIEW_CONFIG_FIELDS,
		} );
	const { view, updateView, isModified, resetToDefault } = useView( {
		kind: 'postType',
		name: postType,
		slug: 'default',
		defaultView: defaultView as View,
		defaultLayouts,
		queryParams: {
			page: query.pageNumber,
			search: query.search,
		},
		onChangeQueryParams: ( params ) => {
			history.navigate(
				addQueryArgs( path, {
					...query,
					pageNumber: params.page,
					search: params.search || undefined,
				} )
			);
		},
	} );
	const viewSyncStatus = view.filters?.find(
		( { field } ) => field === 'sync-status'
	)?.value;
	const { patterns, isResolving } = usePatterns( postType, categoryId, {
		search: view.search,
		syncStatus:
			categoryId === COMPONENTS_GROUP ? undefined : viewSyncStatus,
	} );
	const { patterns: unfilteredPatterns } = usePatterns(
		postType,
		categoryId,
		{ search: view.search }
	);

	const postTypeFields = usePostFields( { postType } );
	// Titles and filters come from the fields. The cards wait for them, because
	// they would move when these show up.
	const hasFields = useSelect(
		( select ) =>
			unlock( select( editorStore ) ).hasFinishedResolution(
				'getEntityFields',
				[ 'postType', postType ]
			),
		[ postType ]
	);
	const fields = useMemo( () => {
		return [
			previewField,
			...( postType === PATTERN_TYPES.user ? [ optionsField ] : [] ),
			...( postType === PATTERN_TYPES.user &&
			patternFilterRules.hasSourceFilter( categoryId )
				? [ sourceField ]
				: [] ),
			...( postTypeFields || [] ).filter(
				( { id }: { id: string } ) =>
					// All components are synced.
					id !== 'sync-status' || categoryId !== COMPONENTS_GROUP
			),
			usedByField,
		];
	}, [ postTypeFields, postType, categoryId ] );

	// Filters stay the same from one list to the next, so some may be of no use in
	// this one. They are left out here, and kept in the preference.
	const [ shownView, onChangeView ] = useMemo( () => {
		const isShown = ( { field }: Filter ) =>
			fields.some( ( { id } ) => id === field );
		const otherFilters = view.filters?.filter(
			( filter ) => ! isShown( filter )
		);
		if ( ! otherFilters?.length ) {
			return [ view, updateView ];
		}
		return [
			{ ...view, filters: view.filters?.filter( isShown ) },
			( newView: View ) =>
				updateView( {
					...newView,
					filters: [ ...( newView.filters ?? [] ), ...otherFilters ],
				} ),
		];
	}, [ view, updateView, fields ] );

	const usedBy = useUsedBy( postType, hasFields && ! isResolving );
	const [ placesOf, setPlacesOf ] = useState< PatternItem | null >( null );
	const usedByContext = useMemo(
		() => ( { usedBy, onShowPlaces: setPlacesOf } ),
		[ usedBy ]
	);
	const usesFilter = shownView.filters?.find(
		( { field } ) => field === usedByField.id
	)?.value;
	// Without the filter, the list stays the same when the uses are there.
	const usedByToFilter = usesFilter ? usedBy : undefined;

	const { data, paginationInfo } = useMemo( () => {
		// Search is managed server-side as well as filters for patterns.
		// However, the author and source filters are done client-side.
		const viewWithoutFilters = { ...shownView };
		delete viewWithoutFilters.search;
		viewWithoutFilters.filters = shownView.filters?.filter(
			( { field } ) =>
				field !== usedByField.id &&
				( postType === TEMPLATE_PART_POST_TYPE ||
					field === 'author' ||
					field === sourceField.id )
		);
		const items = hasFields ? patterns : [];
		return filterSortAndPaginate(
			usesFilter
				? filterByUses( items, usesFilter, usedByToFilter )
				: items,
			viewWithoutFilters,
			fields
		);
	}, [
		patterns,
		shownView,
		fields,
		hasFields,
		postType,
		usesFilter,
		usedByToFilter,
	] );

	const dataWithPermissions = useAugmentPatternsWithPermissions( data );

	const templatePartActions = usePostActions( {
		postType: TEMPLATE_PART_POST_TYPE,
		context: 'list',
	} );
	const patternActions = usePostActions( {
		postType: PATTERN_TYPES.user,
		context: 'list',
	} );
	const editAction = useEditPostAction();
	const registry = useRegistry();

	const [ previewed, setPreviewed ] = useState< PatternItem | null >( null );
	const [ options, setOptions ] = useState<
		Record< string, Record< string, string > | undefined >
	>( {} );
	const onChangeOptions = useCallback(
		( name: string, values?: Record< string, string > ) =>
			setOptions( ( current ) => ( { ...current, [ name ]: values } ) ),
		[]
	);
	const patternOptions = useMemo(
		() => ( { options, onChangeOptions } ),
		[ options, onChangeOptions ]
	);

	const actions = useMemo( () => {
		if ( postType === TEMPLATE_PART_POST_TYPE ) {
			return [ editAction, ...templatePartActions ].filter( Boolean );
		}
		return [
			editAction,
			{
				id: 'preview-pattern',
				label: __( 'Preview' ),
				icon: fullscreen,
				callback: ( [ item ]: PatternItem[] ) => setPreviewed( item ),
			},
			{
				id: 'favorite-pattern',
				label: ( [ item ]: PatternItem[] ) =>
					patternPreferences
						.getFavorites( registry.select )
						?.includes( getPatternName( item ) )
						? __( 'Remove from favorites' )
						: __( 'Add to favorites' ),
				icon: heart,
				callback: ( [ item ]: PatternItem[] ) =>
					patternPreferences.toggleFavorite(
						registry,
						getPatternName( item )
					),
			},
			addToCategoryAction,
			...patternActions,
		].filter( Boolean );
	}, [
		editAction,
		postType,
		templatePartActions,
		patternActions,
		registry,
	] );
	const settings = usePatternSettings();
	const { title, description } = usePagePatternsHeader(
		postType,
		categoryId
	);

	let empty;
	if ( usesFilter && isStillCounting( usedBy ) ) {
		empty = __(
			'WordPress is still counting where things are used. Try again in a few minutes.'
		);
	} else if ( postType === PATTERN_TYPES.user && unfilteredPatterns.length ) {
		empty = (
			<NoPatternsFound
				hiddenCount={ unfilteredPatterns.length }
				onClearFilters={ () =>
					onChangeView( { ...shownView, filters: [] } )
				}
			/>
		);
	} else if ( categoryId === FAVORITES_GROUP && ! view.search ) {
		empty = __(
			'No favorites yet. Select the heart on a pattern to find it here.'
		);
	}

	// Wrap everything in a block editor provider.
	// This ensures 'styles' that are needed for the previews are synced
	// from the site editor store to the block editor store.
	return (
		<ExperimentalBlockEditorProvider settings={ settings }>
			<Page
				className="edit-site-page-patterns-dataviews"
				title={ title }
				headingLevel={ 2 }
				subTitle={ description }
				actions={
					<PatternsActions
						categoryId={ categoryId }
						type={ postType }
					/>
				}
			>
				<PatternOptionsContext.Provider value={ patternOptions }>
					<UsedByContext.Provider value={ usedByContext }>
						<DataViews
							key={ categoryId + postType }
							paginationInfo={ paginationInfo }
							fields={ fields }
							actions={ actions }
							data={ dataWithPermissions }
							getItemId={ ( item ) =>
								( item.name ?? item.id ) as string
							}
							isLoading={
								isResolving ||
								! hasFields ||
								( !! usesFilter && ! usedBy )
							}
							empty={ empty }
							onClickItem={ ( item ) => {
								if ( item.type === PATTERN_TYPES.theme ) {
									if ( editAction.isEligible( item ) ) {
										editAction.callback( [ item ] );
									} else {
										setPreviewed( item );
									}
									return;
								}
								history.navigate(
									`/${ item.type }/${
										[
											PATTERN_TYPES.user,
											TEMPLATE_PART_POST_TYPE,
										].includes( item.type )
											? item.id
											: item.name
									}?canvas=edit`
								);
							} }
							view={ shownView }
							onChangeView={ onChangeView }
							defaultLayouts={ defaultLayouts }
							onReset={ isModified ? resetToDefault : false }
						/>
					</UsedByContext.Provider>
					{ placesOf && (
						<PlacesModal
							item={ placesOf }
							onClose={ () => setPlacesOf( null ) }
						/>
					) }
					{ previewed && (
						<PatternPreviewModal
							item={ previewed }
							onEdit={
								editAction.isEligible( previewed )
									? () => editAction.callback( [ previewed ] )
									: undefined
							}
							onClose={ () => setPreviewed( null ) }
						/>
					) }
				</PatternOptionsContext.Provider>
			</Page>
		</ExperimentalBlockEditorProvider>
	);
}
