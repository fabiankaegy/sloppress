import type { ScreenData } from '@wordpress/routes-admin-app';

/** Something that a site draft changes. */
export interface Item {
	id: number;
	title: string;
	/** The live title, when the site draft changes it. */
	oldTitle: string | null;
	/** The name of the post type, and where it shows when it is not a page. */
	type: string;
	/** The names of what is different. */
	changes: string[];
	/** The live page with marks, or null when the site draft is published. */
	before: string | null;
	/** The page with the changes. */
	after: string;
	editUrl: string | null;
}

/** Something that also changed on the live site. */
export interface Conflict {
	id: string;
	postId: number;
	/** Whether the versions are addresses of pages that show a block, and not texts. */
	isPage: boolean;
	ours: string;
	live: string;
	/** The text of our version, when it is one that can be written again right there. */
	text: string | null;
}

export interface Draft {
	id: number;
	title: string;
	status: string;
	isOpen: boolean;
	isScheduled: boolean;
	/** When it was or will be published, in words. */
	state: string | null;
	canUndo: boolean;
	siteUrl: string;
	link: string | null;
	canPublish: boolean;
	items: Item[];
	conflicts: Conflict[];
}

/** What `wp_admin_app_get_site_drafts_screen()` returns. */
export type SiteDraftsData = ScreenData & {
	nonce: string;
	draft: Draft | null;
	drafts: {
		id: number;
		title: string;
		url: string;
		isOpen: boolean;
		state: string | null;
	}[];
};

export type Action =
	| 'publish'
	| 'undo'
	| 'schedule'
	| 'unschedule'
	| 'resolve'
	| 'remove'
	| 'rename'
	| 'delete';
