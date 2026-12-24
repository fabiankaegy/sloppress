import type { Screen } from '../types';

/** A style of a font, such as "bold". Several files can be for one style. */
export interface FontStyle {
	/** The style and the weight, such as `normal 400`. */
	key: string;
	style: string;
	/** A range for a variable font, such as `100 900`. */
	weight: string;
	src: string | string[];
	/** The URL of a picture. */
	preview: string;
}

export interface Font {
	/** The source and the slug. */
	id: string;
	/** `theme`, `custom` for an installed one, or the slug of a collection. */
	source: string;
	slug: string;
	name: string;
	/** The value for CSS. */
	fontFamily: string;
	/** The URL of a picture of the name. */
	preview?: string;
	postId: number | null;
	canDelete: boolean;
	/** One of the system has one style without a file. */
	faces: FontStyle[];
	/** The keys of the styles that the site uses. */
	active: string[];
}

export interface CollectionView {
	search: string;
	category: string;
	page: number;
	perPage: number;
}

/** A page of a collection to install fonts from. */
export interface FontCollection {
	slug: string;
	name: string;
	description: string;
	/** Whether the user allowed the connection to its server. */
	isAllowed: boolean;
	error: string | null;
	categories: { name: string; slug: string }[];
	fonts: Font[];
	total: number;
	view: CollectionView;
}

/** What `wp_admin_app_get_fonts_screen()` returns. */
export type FontsData = Screen & {
	url: string;
	nonce: string;
	canInstall: boolean;
	collections: { slug: string; label: string }[];
	/** The ID of the font in the URL. */
	font: string | null;
	fonts: Font[];
	/** What loads the fonts. */
	css: string;
	collection: FontCollection | null;
};
