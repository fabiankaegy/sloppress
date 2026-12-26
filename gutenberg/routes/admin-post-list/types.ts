import type { Field, Form, SupportedLayouts, View } from '@wordpress/dataviews';
import type { ScreenData } from '@wordpress/routes-admin-app';
import type { ReactNode } from 'react';
import type { ItemWords } from '../admin-screen/questions';
import type { FieldModule } from '../admin-post-form/form-controls';
import type { PostFormData } from '../admin-post-form/types';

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
	url: string;
	/** For one that somebody saved. */
	saved?: SavedView;
}

export interface SavedView {
	id: number;
	/** Whether everybody who can open the list has it. */
	isShared: boolean;
	canChange: boolean;
	/** The name of the author, when it is somebody else. */
	by: string | null;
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
	| 'phrases'
	| 'format'
> & {
	/** Whether the server has the values to filter by. */
	hasElements?: boolean;
	/** The route of the REST API with the terms to filter by, for a taxonomy with many. */
	searchPath?: string;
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
	context?: 'list' | 'single';
	isPrimary?: boolean;
	supportsBulk?: boolean;
}

/** A post as the REST API has it. */
export type PostRecord = Record< string, any >;

/** What `wp_admin_app_get_post_list_screen()` returns. */
export interface Screen extends ScreenData {
	postType: string;
	labels: Record<
		'views' | 'notFound' | 'notFoundInTrash' | 'search' | 'edit',
		string
	>;
	/** What the posts are. */
	itemWords: ItemWords;
	search: ListSearch;
	viewList: ViewListEntry[];
	/** The slug of the open view. */
	activeView: string;
	/**
	 * The filters of the view that do not work, for example because a plugin is off. The list has no posts then.
	 * With `isSlow`, the site has too many posts for it.
	 */
	missing: { field: string; label: string; isSlow: boolean }[];
	/** Whether the user can give a view to everybody who can open the list. */
	canShareViews: boolean;
	/** The items in a sentence about all of them: "All pages". */
	allItems: string;
	/** What the view is made of. See `wp_admin_app_get_view_layers()`. */
	layers: {
		defaultView: View;
		defaultLayouts: SupportedLayouts;
		activeViewOverrides: ViewOverrides | null;
		persistedView: ViewOverrides | null;
	};
	fields: ListField[];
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

/** What `wp_admin_app_get_post_list()` returns. */
export interface PostListData extends Pagination {
	/** The view that the posts are for. */
	view: View;
	/** Whether the best matches of the search come first. */
	isByRelevance: boolean;
	items: Post[];
	/** The names of the terms in the filters of the view, by their ID. */
	termNames: Record< string, string >;
	/** The form of the post that is open. */
	form: PostFormData | null;
}

/** A post in the list, with its cells. */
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
	fields: ( Field< Record< string, unknown > > & {
		/** The route of the REST API that has the terms. Only the fields of terms have it. */
		searchPath?: string;
		/** Whether people can add a term that does not exist. */
		canCreate?: boolean;
	} )[];
	form: Form;
	/** What plugins have for the fields in JavaScript. */
	modules: FieldModule[];
	/** Whether a field has a control that is only in the file of the form, such as the one for an image. */
	needsControls: boolean;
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
