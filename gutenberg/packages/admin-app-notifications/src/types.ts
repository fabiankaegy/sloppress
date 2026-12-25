/** See `_wp_prepare_notification_action()`. */
export interface Action {
	label: string;
	/** For a phone, and for the button below the question. */
	short?: string;
	url?: string;
	requests?: ActionRequest[];
	/** Whether the requests after one that does not work still run. */
	goesOn?: boolean;
	undo?: { path: string; data?: Record< string, unknown > };
	question?: string;
	done?: string;
	/** What the user writes first. */
	field?: { name: string; label: string; send: string };
}

export interface ActionRequest {
	path?: string;
	ajax?: string;
	data?: Record< string, unknown >;
	hasPages?: boolean;
}

/** See `wp_get_notifications()`. */
export interface Item {
	id: string;
	kind: string;
	title: string;
	longTitle: string;
	line: string;
	text: string;
	isQuote: boolean;
	person: string;
	date: number | null;
	isBroken: boolean;
	facts: string[][];
	actions: Action[];
}

export interface Kind {
	name: string;
	label: string;
	plural: string;
	/** SVG from the icons of WordPress. */
	icon: string;
	isBroken: boolean;
	count: number;
}

export type PageQuery = Record< string, string | number | string[] >;

export interface Answer {
	items: Item[];
	kinds: Kind[];
	/** How many come back tomorrow. */
	later: number;
	/** What to ask for to get the ones after these. */
	next: PageQuery | null;
}
