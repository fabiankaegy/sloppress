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

/** What `wp_admin_app_print_screen_data()` prints. */
export interface ScreenData {
	/** The name of the file, such as `users.php`. */
	file: string;
	title: string;
	classicUrl: string;
	/** An empty array for a form without a layout. */
	form: FormLayout | [];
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
