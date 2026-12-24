export interface LayoutLink {
	text: string;
	url: string;
}

/** What is different from the markup for one field. */
export interface FieldLayout {
	label?: string;
	description?: string;
	control?: 'toggle' | 'select' | 'radio' | 'combobox';
	/** New labels for the options, keyed by value. */
	options?: Record< string, string >;
	placeholder?: string;
	/** Selects an element with a text that replaces `%s` in the description. */
	preview?: string;
	/** Whether the checkbox of the form turns something off. */
	inverted?: boolean;
	visible_when?: { field: string; value: unknown };
}

/** The layout of a form. See `wp_get_admin_app_form_layout()` in core. */
export interface FormLayout {
	/** Selects the form, when it has no `.form-table`. */
	form?: string;
	description?: string;
	link?: LayoutLink;
	sections: {
		id: string;
		title: string;
		description?: string;
		link?: LayoutLink;
		fields: ( string | string[] )[];
	}[];
	fields?: Record< string, FieldLayout >;
}

/** A plugin or theme of a list. See `wp_admin_app_get_plugin_items()` in core. */
export interface ExtensionData {
	version?: string;
	author?: string;
	authorUrl?: string;
	icon?: string;
}

/** A site of the network. See `wp_admin_app_get_site_items()` in core. */
export interface SiteData {
	name: string;
	registered: string;
	updated: string;
}

/** A user of the network. See `wp_admin_app_get_network_user_items()` in core. */
export interface NetworkUserData {
	registered: string;
}

/** An installed theme. See `wp_admin_app_get_theme_items()` in core. */
export interface ThemeData {
	id: string;
	name: string;
	description: string;
	version: string;
	author: string;
	authorUrl: string;
	tags: string;
	screenshot: string;
	/** The name of the theme that this one is a child of. */
	parent: string;
	isActive: boolean;
	isAutoUpdated: boolean;
	/** The version that it can be updated to. */
	newVersion: string;
	canUpdate: boolean;
	/** Why the theme or its update does not work here. */
	problem: string;
	/** The URLs of what the user can do. */
	actions: Partial<
		Record< 'activate' | 'customize' | 'delete' | 'autoupdate', string >
	>;
}

/** A screen of the Tools menu. See `wp_admin_app_get_tool_items()` in core. */
export interface ToolData {
	title: string;
	description: string;
	url: string;
}

/** What `wp_admin_app_print_screen_data()` prints. */
export interface ScreenData {
	/** The name of the file, such as `users.php`. */
	file: string;
	title: string;
	classicUrl: string;
	/** An empty array for a form without a layout. */
	form: FormLayout | [];
	/** The largest file that the media library takes, in bytes. */
	maxUploadSize?: number;
	/** What the markup does not say about the items of a list, keyed by item. */
	items?: Record< string, unknown >;
}

/** A screen that the server renders. The shell of the app loads it. */
export interface AdminScreen {
	/** The URL below the admin, such as `/users.php?role=author`. */
	name: string;
	data: ScreenData;
	/** The admin notices. */
	notices: HTMLElement;
	/** The markup of the screen, which is on the page, but hidden. */
	content: HTMLElement;
	/** Sends a request that changes something, shows the answer, and returns its notices. */
	submit: ( url: string, init?: RequestInit ) => Promise< HTMLElement >;
	/** Opens the link of a click that does not get to the page. */
	openLink: ( event: MouseEvent ) => void;
}
