import type { TemplatePartArea, WpTemplatePart } from '@wordpress/core-data';
import type { ViewListItem } from '../sidebar-dataviews/types';
import type { SidebarNavigationItemProps } from '../sidebar-navigation-item/types';
import type { SidebarNavigationScreenProps } from '../sidebar-navigation-screen/types';

/**
 * A pattern category with the number of patterns in it. The categories that
 * users create also have an `id` and a `slug`.
 */
export interface PatternCategory {
	name: string;
	label: string;
	count: number;
	description?: string;
	/** Whether it only has patterns for template parts. */
	isSitePart?: boolean;
	id?: number;
	slug?: string;
}

/**
 * A template part area with its template parts. The known areas start empty,
 * and the areas of the theme fill them in.
 */
export type TemplatePartAreaGroup = Partial< TemplatePartArea > & {
	templateParts?: WpTemplatePart[];
};

export interface CategoryItemProps {
	count: number;
	icon?: SidebarNavigationItemProps[ 'icon' ];
	id: string;
	isActive: boolean;
	label: string;
	type: string;
}

export interface CategoriesGroupProps {
	templatePartViews?: ViewListItem[];
	patternViews?: ViewListItem[];
	/** Slugs of the categories that only have patterns for template parts. */
	sitePartCategories: string[];
	templatePartCounts: Record< string, number >;
	patternCounts: Record< string, number >;
	currentCategory: string;
	currentType: string;
}

export interface SidebarNavigationScreenPatternsProps {
	backPath?: SidebarNavigationScreenProps[ 'backPath' ];
}
