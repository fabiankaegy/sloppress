import type { ScreenData } from '@wordpress/routes-admin-app';

export type FactType = 'string' | 'date' | 'url';

/** What someone can change about a fact. */
export interface FactValues {
	label: string;
	type: FactType;
	/** Plain text. A date is written as YYYY-MM-DD. */
	value: string;
}

/** A value that every text of the site can use. */
export interface Fact extends FactValues {
	/** Identifies the fact in the content. It stays when the name changes. */
	key: string;
	/** The number of places that use it. */
	places: number;
	/** Whether it comes from a plugin. */
	isReadOnly: boolean;
}

/** What `wp_admin_app_get_site_facts()` returns. */
export interface SiteFactsData extends ScreenData {
	/** Proves to the server functions that the screen sent the request. */
	nonce: string;
	facts: Fact[];
	/** The key of the fact to edit when the screen opens. */
	openKey: string | null;
}

export interface SaveResult {
	/** The key of the fact. Empty when it was not saved. */
	key: string;
	error: string | null;
	field: keyof FactValues | null;
}

/** A place that uses a fact. */
export interface FactPlace {
	id: string;
	title: string;
	/** The name of the post type, or "Widget". */
	type: string;
	url: string | null;
}

export type ServerFunctions = typeof import( './actions' );
