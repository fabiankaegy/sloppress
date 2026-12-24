import type { ScreenData } from '@wordpress/routes-admin-app';
import type {
	Choice,
	ChoiceKind,
	StylesConfig,
} from '../../../packages/editor/src/components/styles-screen/choices';

export type { ChoiceKind };

/** The colors and fonts to pick from, as `getChoices()` makes them. */
export type ShownChoice = Omit< Choice, 'config' >;

/** What the server needs for them. */
export interface ChoicesData {
	variations: StylesConfig[];
	base: StylesConfig;
	user: StylesConfig;
}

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
	/** What the URL opens next to the controls. Without that, it depends on the section. */
	preview: PreviewKind | null;
	/** Pages of the site to pick from. The first one is the homepage. */
	pages: PreviewPage[];
}

export type PreviewKind = 'site' | 'stylebook';

/** A page to pick for the preview. See `wp_get_styles_preview_pages()`. */
export interface PreviewPage {
	title: string;
	/** What it is, such as "Post". */
	info?: string;
	url: string;
}

/** What the page in the preview says about itself. See `wp_print_styles_preview_page()`. */
export interface OpenPage {
	title: string;
	editUrl: string | null;
	editLabel: string;
}
