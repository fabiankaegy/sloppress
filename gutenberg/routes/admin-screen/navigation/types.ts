import type { ScreenData } from '@wordpress/routes-admin-app';

/** A setting of a block that is not a link. */
export interface BlockField {
	id: string;
	type: 'text' | 'boolean';
	label: string;
	default: unknown;
}

/** What the screen knows about an item. See `wp_admin_app_describe_menu_item()`. */
export interface ItemInfo {
	kind:
		| 'homepage'
		| 'page'
		| 'posts-page'
		| 'post'
		| 'archive'
		| 'category'
		| 'tag'
		| 'link'
		| 'folder'
		| 'block';
	kindLabel: string;
	label: string;
	/** The title of the page or archive. The label can be another one. */
	original?: string;
	/** The same for all links to one page or archive. Links, folders and blocks have none. */
	identity?: string;
	/** The address without the domain, such as `/about/`. */
	path?: string;
	viewUrl?: string;
	/** The name of the status, when it is not published. */
	status?: string | null;
	/** Whether what the item links to is in the trash or deleted. */
	isGone?: boolean;
	editUrl?: string;
	templateUrl?: string | null;
	/** The settings of a block that is not a link. */
	fields?: BlockField[];
}

/** An item of the menu, which is a block. See `wp_get_menu_items()`. */
export interface MenuItem {
	uid: string;
	name: string;
	attrs: Record< string, unknown >;
	/** The markup of a block that is not a link. */
	content: string;
	children: MenuItem[];
	/** What someone entered in the fields of plugins, as a form sends it. Only in a classic menu. */
	fields?: string;
	info: ItemInfo;
}

/** Everything that someone can change about a menu. See `WP_Editable_Menu::save()`. */
export interface MenuState {
	name: string;
	items: MenuItem[];
	/** The names of the places that show the menu. */
	locations: string[];
	/** Whether the menu gets each new page at the top level. */
	hasNewPages: boolean;
}

/** A kind of item. See `wp_admin_app_get_menu_item_sources()`. */
export interface Source {
	id: string;
	label: string;
}

/** What `wp_admin_app_find_menu_items()` returns. */
export interface FoundItems {
	items: MenuItem[];
	hasMore: boolean;
}

/** Where visitors see the menu. See `wp_admin_app_get_menu_reach()`. */
export interface MenuLocation {
	label: string;
	/** The editor of the template or template part. */
	url: string;
	isEverywhere: boolean;
	templates: string[];
}

/** A place that can show any menu. See `WP_Editable_Menu::get_locations()`. */
export interface MenuPlace {
	name: string;
	label: string;
	/** The key of the menu that is there now. */
	menu: string;
}

/** Another menu. See `wp_admin_app_get_menu_choices()`. */
export interface MenuChoice {
	key: string;
	name: string;
	isClassic: boolean;
	url: string;
}

/** What is next to the menu: the settings of an item, or the site. */
export type PanelView = 'fields' | 'visual';

/** What `wp_admin_app_get_navigation_screen()` returns. */
export interface NavigationData extends ScreenData {
	/** Where someone edits the blocks of the menu, if they can. */
	editUrl: string | null;
	/** The classic screen, for the fields of plugins that do not work here. */
	fieldsUrl: string | null;
	previewNonce: string;
	/** The homepage of the site, for the preview of a menu without pages. */
	homeUrl: string;
	/** The name of the draft that the preview shows. */
	draft: string;
	/** What identifies the menu, or `new`. It is empty when the site has no menu. */
	key: string;
	isNew: boolean;
	/** Whether it is a menu of a classic theme, which only has links. */
	isClassic: boolean;
	/** Opens a copy with blocks, for a classic menu that the theme does not show. */
	convertUrl: string | null;
	/** Finds out whether someone else changed the menu. */
	version: string;
	menus: MenuChoice[];
	menu: MenuItem[];
	hasNewPages: boolean;
	locations: string[];
	places: MenuPlace[];
	shownIn: MenuLocation[];
	/** What the user chose the last time. */
	view: PanelView | null;
	sources: Source[];
	/** What the picker shows before someone types. */
	suggestions: FoundItems;
	canCreatePage: boolean;
	/** The identity of the page that the URL opens. */
	selected: string;
}
