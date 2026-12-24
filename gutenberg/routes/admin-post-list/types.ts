import type { Field, Form, SupportedLayouts, View } from '@wordpress/dataviews';
import type { FieldModule, ScreenData } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import type { ItemWords } from '../admin-screen/questions';

export type { View };

/** The query arguments of the screen's URL, as the classic list has them. */
export interface ListSearch {
	post_type?: string;
	post_status?: string;
	author?: string;
	s?: string;
	paged?: string;
	/** The slug of a registered view that the arguments above cannot open. */
	view?: string;
	/** The ID of the post in the preview. */
	post?: string;
	/** The ID of the post whose form is open, or `new`. */
	edit?: string;
	/** What the posts have to use, such as `wp_block:12`. */
	uses?: string;
}

/** A part of a view, on top of another one. */
export type ViewOverrides = Partial< Omit< View, 'type' | 'layout' > > & {
	type?: View[ 'type' ];
	layout?: Record< string, unknown >;
	/** The columns of the table, while the list with the preview is open. */
	tableFields?: string[];
};

export interface ViewListEntry {
	title: string;
	slug: string;
	count?: number | null;
	view?: ViewOverrides;
}

export interface Element {
	value: number | string;
	label: string;
}

/** What the server knows about a field of the list. */
export type ListField = Pick<
	Field< Item >,
	| 'id'
	| 'label'
	| 'type'
	| 'elements'
	| 'enableHiding'
	| 'enableSorting'
	| 'enableGlobalSearch'
	| 'filterBy'
> & {
	/** Whether the server has the values to filter by. */
	hasElements?: boolean;
	/** The script modules of the plugin that registered the field. */
	registered?: string[];
};

export interface ListAction {
	id: string;
	label: string;
	supportsBulk: boolean;
}

/** An action that a plugin registered. Its script modules can run it. */
export interface PluginAction {
	id: string;
	label: string;
	modules: string[];
	context?: 'list' | 'single' | 'page-header';
	isPrimary?: boolean;
	supportsBulk?: boolean;
}

/** A post as the REST API has it. */
export type PostRecord = Record< string, any >;

/** What `wp_admin_app_get_post_list_screen()` returns. */
export interface Screen extends ScreenData {
	postType: string;
	/** Proves to the server functions that the screen sent the request. */
	nonce: string;
	userId: number;
	labels: Record<
		'views' | 'notFound' | 'notFoundInTrash' | 'search' | 'edit',
		string
	>;
	/** What the posts are. */
	itemWords: ItemWords;
	/** Whether the site has a page for each post. */
	hasPreview: boolean;
	search: ListSearch;
	defaultView: View;
	defaultLayouts?: SupportedLayouts;
	viewList: ViewListEntry[];
	persistedView: ViewOverrides | null;
	fields: ListField[];
	/** The fields that the classic list shows and the default view may not have. */
	columns: string[];
	/** The columns of plugins, and the comments column. */
	pluginColumns: string[];
	/** The views of plugins, which open the classic list. */
	pluginViews: { label: string; count: number | null; url: string }[];
	actions: ListAction[];
	pluginActions: PluginAction[];
	/** The bulk actions of plugins. */
	bulkActions: { id: string; label: string }[];
	bulkUrl: string;
	/** Whether the list has a form for its posts, because they have no content to write. */
	hasForm: boolean;
}

/** The form of a post, next to the list or over it. */
export interface PostDetail {
	id: number;
	form: ReactNode;
}

/** A post, as `wp_admin_app_get_posts()` returns it. */
export interface Post {
	id: number;
	title: string;
	/** The depth in the tree. */
	level: number;
	status: string;
	statusLabel: string;
	/** What else there is to know, such as "Sticky". */
	states: string[];
	/** The actions that the user can take on it. */
	actions: string[];
	link: string;
	revisions: { count: number; id: number } | null;
	order: number;
	image?: string;
	hasImage?: boolean;
	/** The values of the fields that the view shows. */
	values?: Record< string, unknown >;
	/** The markup of the cells of plugins, by column. */
	cells: Record< string, string >;
	/** The markup of the row actions of plugins, by name. */
	rowActions: Record< string, string >;
	/** For the JavaScript of plugins, when there is some. */
	record: PostRecord | null;
	/** Whether visitors see it as the homepage, or as the page with the latest posts. */
	sitePage: 'homepage' | 'posts' | null;
	/** Where it opens, when that is not the editor for its content. */
	editUrl: string | null;
}

export interface Pagination {
	totalItems: number;
	totalPages: number;
}

export interface PostList extends Pagination {
	items: Post[];
}

/** A post in the browser, with the cells that the server rendered. */
export type Item = Pick<
	Post,
	| 'id'
	| 'title'
	| 'level'
	| 'status'
	| 'states'
	| 'actions'
	| 'link'
	| 'revisions'
	| 'order'
	| 'rowActions'
	| 'record'
	| 'sitePage'
	| 'editUrl'
> & {
	cells: Record< string, ReactNode >;
	/** The name of the status, when the title has it because there is no column for it. */
	statusLabel?: string;
	/** Whether it is one of all posts that match, which only have what the actions of core need. */
	isPartial?: boolean;
};

/** Posts that are the same, from `wp_admin_app_get_all_posts()`. */
export interface PostGroup extends Pick<
	Post,
	'status' | 'actions' | 'sitePage'
> {
	ids: number[];
}

export interface ActionResult {
	done: number;
	errors: string[];
}

/** What `wp_admin_app_get_quick_edit()` returns. */
export interface QuickEditData {
	/** The posts. With more than one, it is a bulk edit. */
	ids: number[];
	/** The values of the post, as the REST API has them. */
	item: Record< string, unknown >;
	fields: Field< Record< string, unknown > >[];
	form: Form;
	/** What plugins have for the fields in JavaScript. */
	modules: FieldModule[];
}

export interface QuickEditResult extends ActionResult {
	/** The messages for values that are not valid, by field. */
	fieldErrors: Record< string, string >;
}

/** A page that someone can choose. */
export interface PageOption {
	value: string;
	label: string;
}

/** What `wp_admin_app_get_homepage_settings()` returns. */
export interface HomepageSettingsData {
	homepage: PageOption | null;
	posts: PageOption | null;
	/** The first pages, before someone searches. */
	pages: PageOption[];
	canCreate: boolean;
}

/** A page that exists, or the title of one to create. */
export type ChosenPage = { id: number } | { title: string };

export type ServerFunctions = typeof import( './actions' );
