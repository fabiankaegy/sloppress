import type { SupportedLayouts } from '@wordpress/dataviews';
import type { ScreenData } from '@wordpress/routes-admin-app';
import type {
	ListAction,
	ListField,
	PluginAction,
	PostRecord,
	View,
	ViewOverrides,
} from '../../admin-post-list/types';

export interface PatternOption {
	name: string;
	label: string;
	default: string;
	/** A choice has a color when it changes the background. */
	choices: { value: string; label: string; color: string | null }[];
}

export interface PatternSlot {
	name: string;
	/** The names of the blocks and patterns that it accepts. Without any, that is everything. */
	accepts: string[];
}

export interface Pattern {
	/** The name that it has in the inserter. */
	id: string;
	title: string;
	description: string;
	keywords: string[];
	/** The names of its categories. */
	categories: string[];
	/** `user`, or what the REST API says about a pattern from code. */
	source: string;
	/** Who created it, if that was a user. */
	author: string | null;
	isOwn: boolean;
	/** Whether changes show up everywhere it is used. */
	isSynced: boolean;
	/** Whether the site changed a pattern from code. */
	isCustomized: boolean;
	/** Which site draft changes it, as text. The list shows the live version. */
	siteDraft: string | null;
	/** Whether the file has a new version of a pattern that the site changed. */
	hasUpdate: boolean;
	isPage: boolean;
	isSitePart: boolean;
	/** The titles of the blocks in it. */
	blocks: string[];
	/** The start of its text. */
	text: string;
	options: PatternOption[];
	slots: PatternSlot[];
	/** The URL of the page that shows it. */
	preview: string;
	/** How large that page is, about. */
	size: { width: number; height: number };
	/** The editor, if the user can edit it. */
	editUrl: string | null;
	revisions: { count: number; id: number } | null;
	/** The actions that the user can take on it. */
	actions: string[];
	/** For the JavaScript of plugins, when there is some. */
	record: PostRecord | null;
}

/** A pattern as PHP sends it, with the blocks that the height is estimated from. */
export type PatternItem = Omit< Pattern, 'size' > & {
	/** The width of the content on the site, or null for a pattern that is wider than that. */
	contentWidth: number | null;
	outline: Parameters<
		typeof import( '../../../packages/block-editor/src/components/pattern-library/estimate' ).estimateRatio
	>[ 0 ];
};

export interface PatternCategory {
	name: string;
	label: string;
	description: string;
	/** The ID of the term, for a category that a user created. */
	id: number | null;
}

export interface NewPattern {
	title: string;
	/** The labels or the names. New ones are created. */
	categories?: string[];
	isSynced?: boolean;
	/** The blocks, from a file. */
	content?: string;
	/** The ID of the pattern to copy. */
	copy?: string;
}

export interface ExportedFile {
	name: string;
	/** In Base64. */
	data: string;
	type: string;
}

/** The options that are chosen in the list, by the ID of the pattern. They only change the previews. */
export type ChosenOptions = Record< string, Record< string, string > >;

/** What `wp_admin_app_get_patterns_screen()` returns, with the height of each preview. */
export interface PatternsData extends ScreenData {
	/** The URL of the list without any filters. */
	url: string;
	nonce: string;
	labels: { add: string; notFound: string };
	/** The query arguments of the URL. */
	search: {
		s?: string;
		paged?: string;
		group?: string;
		category?: string;
		source?: string;
		pattern?: string;
	};
	defaultView: View;
	defaultLayouts?: SupportedLayouts;
	persistedView: ViewOverrides | null;
	/** The IDs of the patterns that the user marked. */
	favorites: string[];
	fields: ListField[];
	actions: ListAction[];
	pluginActions: PluginAction[];
	categories: PatternCategory[];
	canCreate: boolean;
	canManageTerms: boolean;
	/** Whether the patterns of the pattern directory are here. */
	hasDirectory: boolean;
	items: Pattern[];
}
