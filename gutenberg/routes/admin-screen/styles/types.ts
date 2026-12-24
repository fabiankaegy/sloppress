import type { ScreenData } from '@wordpress/routes-admin-app';

/** What `wp_admin_app_get_styles_screen()` returns. */
export interface StylesData extends ScreenData {
	/** The URL of the screen, with the theme that it is a preview of. */
	url: string;
	/** A classic theme only has the Style Book. */
	isBlockTheme: boolean;
	/** The URL of the site as a preview, or null when the admin can not reach into it. */
	previewUrl: string | null;
	/** The paths of the sections that the theme has settings for. */
	sections: string[];
	/** The number of revisions. */
	revisions: number;
	canEditCss: boolean;
	/** The theme that this is a preview of, when it is not the active one. */
	theme: { title: string; activateUrl: string; closeUrl: string } | null;
	/** The path of the section that is open, from the URL. */
	section: string;
	/** Whether the URL opens the Style Book. */
	isStyleBook: boolean;
}
