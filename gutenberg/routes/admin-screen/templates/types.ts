import type { ScreenData } from '@wordpress/routes-admin-app';
import type { SupportedLayouts } from '@wordpress/dataviews';
import type { Screen as AdminScreenData } from '../types';
import type {
	ListAction,
	ListField,
	PluginAction,
	PostRecord,
	View,
	ViewOverrides,
} from '../../admin-post-list/types';

export interface Template {
	id: string;
	title: string;
	description: string;
	/** The name of the theme, the plugin or the user that it is from. */
	author: string;
	isFromTheme: boolean;
	/** The area of a template part. */
	area: string;
	slug: string;
	/** What a template is for, by the name of the group. */
	group: string;
	/** Whether visitors see it on the homepage. */
	isHomepage: boolean;
	/** Whether it is different from the file of the theme or the plugin. */
	isCustomized: boolean;
	/** Which site draft changes it, as text. The list shows the live version. */
	siteDraft: string | null;
	/** The URL of the page that shows it. */
	preview: string;
	revisions: { count: number; id: number } | null;
	/** The actions of core that the user can take on it. */
	actions: string[];
	/** For the JavaScript of plugins, when there is some. */
	record: PostRecord | null;
}

/** The items that can have a template of their own, such as posts, and what to call them. */
export interface ChoiceItems {
	type: 'post' | 'term' | 'user';
	name: string;
	singular: string;
	all: string;
	search: string;
	notFound: string;
}

/** What a new template can be for. */
export interface Choice {
	slug: string;
	title: string;
	description: string;
	exists: boolean;
	items: ChoiceItems | null;
}

export interface NewTemplate {
	title: string;
	/** Without one, it is a custom template. */
	slug?: string;
	description?: string;
	area?: string;
	/** The ID of the template part to copy. */
	copy?: string;
}

export interface FoundItem {
	title: string;
	link: string;
	template: NewTemplate;
}

export interface Area {
	area: string;
	label: string;
	description: string;
}

/** What `wp_admin_app_get_templates_screen()` returns. */
export interface TemplatesData extends ScreenData {
	tabs: AdminScreenData[ 'tabs' ];
	postType: 'wp_template' | 'wp_template_part';
	/** The URL of the list without any filters. */
	url: string;
	nonce: string;
	labels: { add: string; notFound: string };
	/** The query arguments of the URL. */
	search: { s?: string; paged?: string; area?: string; author?: string };
	defaultView: View;
	defaultLayouts?: SupportedLayouts;
	persistedView: ViewOverrides | null;
	fields: ListField[];
	actions: ListAction[];
	pluginActions: PluginAction[];
	/** The groups that have templates, in their order. */
	groups: { name: string; label: string }[];
	areas: Area[];
	choices: Choice[];
	exportUrl: string | null;
	items: Template[];
}
