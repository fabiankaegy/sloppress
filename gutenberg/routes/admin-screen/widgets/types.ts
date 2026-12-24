/** Where widgets are. */
export interface WidgetArea {
	id: string;
	name: string;
	/** HTML. */
	description: string;
	/** `inactive` for the widgets that nobody uses, and `orphaned` for an area that the theme does not have any more. */
	kind: 'theme' | 'inactive' | 'orphaned';
	/** The IDs of its widgets. */
	widgets: string[];
}

export interface WidgetInfo {
	/** What kind of widget it is. */
	name: string;
	/** What someone called it. */
	title: string;
	hasOptions: boolean;
}

/** What `wp_admin_app_read_available_widget()` returns. */
export interface AvailableWidget extends WidgetInfo {
	/** The ID, or the first part of it when there can be several. */
	id: string;
	description: string;
	/** The number of the next one, or null when there can only be one. */
	number: number | null;
	isUsed: boolean;
	/** The markup, with `__i__` for the number. */
	html: string;
}

/** What `wp_admin_app_read_widgets()` returns. */
export interface Widgets {
	type: 'widgets';
	areas: WidgetArea[];
	widgets: Record< string, WidgetInfo >;
	available: AvailableWidget[];
	nonce: string;
	inactiveNonce: string;
}
