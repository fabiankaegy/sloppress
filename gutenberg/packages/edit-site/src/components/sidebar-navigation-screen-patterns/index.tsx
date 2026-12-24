import {
	__experimentalItemGroup as ItemGroup,
	__experimentalItem as WCItem,
} from '@wordpress/components';
import { useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { grid, home, page, symbol } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { privateApis as routerPrivateApis } from '@wordpress/router';
import type { View } from '@wordpress/dataviews';
import { useView, useViewConfig } from '@wordpress/views';
import SidebarNavigationScreen from '../sidebar-navigation-screen';
import CategoryItem from './category-item';
import {
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_TYPES,
	PATTERN_USER_CATEGORY,
	TEMPLATE_PART_POST_TYPE,
	TEMPLATE_PART_ALL_AREAS_CATEGORY,
} from '../../utils/constants';
import {
	COMPONENTS_GROUP,
	FAVORITES_GROUP,
	PAGES_GROUP,
} from '../page-patterns/pattern-groups';
import { getViewSources } from '../page-patterns/pattern-source';
import usePatternCategories from './use-pattern-categories';
import useTemplatePartAreas from './use-template-part-areas';
import { unlock } from '../../lock-unlock';
import type { ViewListItem } from '../sidebar-dataviews/types';
import type {
	CategoriesGroupProps,
	SidebarNavigationScreenPatternsProps,
} from './types';

const VIEW_CONFIG_FIELDS = [ 'view_list' ];
const PATTERN_VIEW_CONFIG_FIELDS = [
	'default_view',
	'default_layouts',
	'view_list',
];

const { heart } = unlock( blockEditorPrivateApis );
const { useLocation } = unlock( routerPrivateApis );

// Listed before the categories, without a heading.
const GENERAL_VIEWS = [
	PATTERN_DEFAULT_CATEGORY,
	PATTERN_USER_CATEGORY,
	FAVORITES_GROUP,
	COMPONENTS_GROUP,
	PAGES_GROUP,
];

const ICONS: Record< string, typeof symbol > = {
	[ PATTERN_DEFAULT_CATEGORY ]: grid,
	[ PATTERN_USER_CATEGORY ]: home,
	[ FAVORITES_GROUP ]: heart,
	[ COMPONENTS_GROUP ]: symbol,
	[ PAGES_GROUP ]: page,
};

function Heading( { children }: { children: string } ) {
	return (
		<Text
			variant="heading-sm"
			render={ <h2 /> }
			className="edit-site-sidebar-navigation-screen-patterns__heading"
		>
			{ children }
		</Text>
	);
}

function CategoriesGroup( {
	templatePartViews,
	patternViews,
	templatePartCounts,
	patternCounts,
	sitePartCategories,
	currentCategory,
	currentType,
}: CategoriesGroupProps ) {
	const views = ( patternViews ?? [] ).filter(
		// Favorites are also there without any, as in the inserter. The current
		// list stays when a filter hides the last pattern in it.
		( { slug } ) =>
			patternCounts[ slug ] ||
			slug === FAVORITES_GROUP ||
			( slug === currentCategory && currentType === PATTERN_TYPES.user )
	);
	const isGeneral = ( { slug }: ViewListItem ) =>
		GENERAL_VIEWS.includes( slug );
	const isSitePartView = ( { slug }: ViewListItem ) =>
		sitePartCategories.includes( slug );
	const sections = views.filter(
		( view ) => ! isGeneral( view ) && ! isSitePartView( view )
	);
	const siteParts = views.filter( isSitePartView );

	const renderPatternView = ( view: ViewListItem ) => (
		<CategoryItem
			key={ view.slug }
			count={ patternCounts[ view.slug ] }
			label={ view.title }
			icon={ ICONS[ view.slug ] }
			id={ view.slug }
			type={ PATTERN_TYPES.user }
			isActive={
				currentCategory === `${ view.slug }` &&
				currentType === PATTERN_TYPES.user
			}
		/>
	);

	return (
		<ItemGroup className="edit-site-sidebar-navigation-screen-patterns__group">
			{ views.filter( isGeneral ).map( renderPatternView ) }
			{ sections.length > 0 && <Heading>{ __( 'Sections' ) }</Heading> }
			{ sections.map( renderPatternView ) }
			{ siteParts.length > 0 && (
				<Heading>{ __( 'Site parts' ) }</Heading>
			) }
			{ siteParts.map( renderPatternView ) }
			{ templatePartCounts[ TEMPLATE_PART_ALL_AREAS_CATEGORY ] > 0 && (
				<Heading>{ __( 'Template parts' ) }</Heading>
			) }
			{ templatePartViews
				?.filter( ( { slug } ) => templatePartCounts[ slug ] )
				.map( ( view ) => (
					<CategoryItem
						key={ view.slug }
						count={ templatePartCounts[ view.slug ] }
						label={ view.title }
						id={ view.slug }
						type={ TEMPLATE_PART_POST_TYPE }
						isActive={
							currentCategory === view.slug &&
							currentType === TEMPLATE_PART_POST_TYPE
						}
					/>
				) ) }
		</ItemGroup>
	);
}

export default function SidebarNavigationScreenPatterns( {
	backPath,
}: SidebarNavigationScreenPatternsProps ) {
	const {
		query: { postType = 'wp_block', categoryId },
	} = useLocation();
	const currentCategory =
		categoryId ||
		( postType === PATTERN_TYPES.user
			? PATTERN_DEFAULT_CATEGORY
			: TEMPLATE_PART_ALL_AREAS_CATEGORY );

	const { view_list: templatePartViews } = useViewConfig( {
		kind: 'postType',
		name: TEMPLATE_PART_POST_TYPE,
		fields: VIEW_CONFIG_FIELDS,
	} );
	const {
		default_view: defaultView,
		default_layouts: defaultLayouts,
		view_list: patternViews,
	} = useViewConfig( {
		kind: 'postType',
		name: PATTERN_TYPES.user,
		fields: PATTERN_VIEW_CONFIG_FIELDS,
	} );
	// The view of the list, so that the counts are those of what it shows.
	const { view } = useView( {
		kind: 'postType',
		name: PATTERN_TYPES.user,
		slug: 'default',
		defaultView: defaultView as View,
		defaultLayouts,
	} );

	const { templatePartAreas, isLoading, hasTemplateParts } =
		useTemplatePartAreas();
	const templatePartCounts = useMemo( () => {
		const counts: Record< string, number > = {
			[ TEMPLATE_PART_ALL_AREAS_CATEGORY ]: 0,
		};
		Object.entries( templatePartAreas ).forEach(
			( [ area, { templateParts } ] ) => {
				const count = templateParts?.length || 0;
				counts[ area ] = count;
				counts[ TEMPLATE_PART_ALL_AREAS_CATEGORY ] += count;
			}
		);
		return counts;
	}, [ templatePartAreas ] );
	const { patternCategories } = usePatternCategories(
		getViewSources( view )
	);
	const patternCounts = useMemo( () => {
		const counts: Record< string, number > = {};
		patternCategories.forEach( ( cat ) => {
			counts[ cat.name ] = cat.count;
		} );
		return counts;
	}, [ patternCategories ] );

	const sitePartCategories = useMemo(
		() =>
			patternCategories
				.filter( ( { isSitePart } ) => isSitePart )
				.map( ( { name } ) => name ),
		[ patternCategories ]
	);

	const hasPatterns = patternCounts[ PATTERN_DEFAULT_CATEGORY ] > 0;

	return (
		<SidebarNavigationScreen
			title={ __( 'Patterns' ) }
			description={ __(
				'Manage what patterns are available when editing your site.'
			) }
			isRoot={ ! backPath }
			backPath={ backPath }
			content={
				<>
					{ isLoading && __( 'Loading items…' ) }
					{ ! isLoading && (
						<>
							{ ! hasTemplateParts && ! hasPatterns && (
								<ItemGroup className="edit-site-sidebar-navigation-screen-patterns__group">
									<WCItem>{ __( 'No items found' ) }</WCItem>
								</ItemGroup>
							) }
							<CategoriesGroup
								templatePartViews={ templatePartViews }
								patternViews={ patternViews }
								templatePartCounts={ templatePartCounts }
								patternCounts={ patternCounts }
								sitePartCategories={ sitePartCategories }
								currentCategory={ currentCategory }
								currentType={ postType }
							/>
						</>
					) }
				</>
			}
		/>
	);
}
