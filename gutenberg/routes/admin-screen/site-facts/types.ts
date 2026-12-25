import type { ScreenData } from '@wordpress/routes-admin-app';

export interface FactValues {
	label: string;
	/** The value, as plain text. */
	value: string;
}

/** A value that texts of the site repeat, such as a phone number. */
export interface Fact extends FactValues {
	/** Identifies the fact in the content. */
	key: string;
}

/** What is wrong, by field. */
export type Errors = Record< string, string >;

/** What `wp_admin_app_get_site_facts_screen()` returns. */
export interface SiteFactsData extends ScreenData {
	facts: Fact[];
	/** The key of the fact in the URL, or `new`. */
	open: string | null;
}
