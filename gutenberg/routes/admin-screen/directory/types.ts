/** What the user can do with a plugin or a theme, or what the button says instead. */
export interface ItemAction {
	/** Null when the button is only a text, such as "Active". */
	type: 'install' | 'update' | 'activate' | null;
	label: string;
	/** The label with the name of the plugin or theme. */
	name: string | null;
	/** Null when it does not work here. */
	url: string | null;
	/** The file of an installed plugin. */
	plugin: string | null;
	isActive: boolean;
}

/** What `wp_admin_app_read_plugin_card()` returns. */
export interface Plugin {
	slug: string;
	name: string;
	icon: string | null;
	author: string;
	description: string;
	/** Why it does not work here, or which other plugins it needs. */
	notes: { isError: boolean; html: string }[];
	action: ItemAction | null;
	/** The markup of the links that plugins add. */
	links: string[];
	/** From 0 to 100. */
	rating: number;
	ratingCount: number;
	installs: string;
	updated: string;
	/** What to say when nobody has tested it with this version of WordPress. */
	untested: string;
}

/** What `wp_admin_app_get_directory_theme()` returns. */
export interface Theme {
	slug: string;
	name: string;
	author: string;
	description: string;
	screenshot: string;
	version: string;
	/** From 0 to 100. */
	rating: number;
	ratingCount: number;
	installs: string;
	updated: string;
	requires: string;
	requiresPhp: string;
	/** The name of the parent theme. */
	parent: string;
	/** The labels of the tags, by their slug. */
	tags: Record< string, string >;
	/** The page on WordPress.org. */
	url: string;
	/** A site with the theme. */
	previewUrl: string;
	/** Why it does not work here. */
	problem: string | null;
	isInstalled: boolean;
	action: ItemAction | null;
	/** The URL that shows this site with the theme. */
	livePreview: string | null;
}

/** What `wp_admin_app_read_plugin_upload()` returns. */
export interface Upload {
	url: string;
	nonce: string;
	field: string;
	label: string;
	help: string;
}

/** What the directories of plugins and themes have in common. */
export interface Directory< Item > {
	items: Item[];
	totalItems: number;
	totalPages: number;
	page: number;
	tab: string;
	search: string;
	searchType: string;
	/** Why the directory did not answer. */
	problem: string | null;
	upload: Upload | null;
	favorites: { user: string; nonce: string } | null;
}

/** What `wp_admin_app_read_plugin_directory()` returns. */
export interface PluginDirectory extends Directory< Plugin > {
	itemType: 'plugin';
}

/** What `wp_admin_app_read_theme_directory()` returns. */
export interface ThemeDirectory extends Directory< Theme > {
	itemType: 'theme';
	/** Whether themes get enabled for all sites, and not activated. */
	isNetwork: boolean;
	/** The theme whose details are open, when it is not one of the items. */
	theme: Theme | null;
	groups: { label: string; features: { id: string; label: string }[] }[];
	/** The features that the user has picked. */
	features: string[];
}
