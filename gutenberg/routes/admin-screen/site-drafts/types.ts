import type { ScreenData } from '@wordpress/routes-admin-app';

/** One part of a change, such as a paragraph. */
export interface Part {
	id: string;
	/** The mark on the page. */
	mark: string;
	kind: 'added' | 'changed' | 'removed';
	/** What it is, such as "Paragraph" or "Title". */
	label: string;
	/** Its text, word by word. */
	words: { kind: 'same' | 'new' | 'gone'; text: string }[];
	/** What is different apart from the text. The name is null when the label says it. */
	settings: { name: string | null; from: string; to: string }[];
	images: { from: string | null; to: string | null } | null;
	state: 'accepted' | 'rejected' | null;
	reason: string | null;
}

export interface Decision {
	/** Without it, the decision is for the whole page. */
	partId?: string;
	/** An empty text takes a decision back. */
	state: 'accepted' | 'rejected' | '';
	reason?: string;
}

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
	/** What someone can accept or reject. Only a suggestion has them. */
	parts: Part[];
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
	isPending: boolean;
	/** Who made it, with the name of an app. */
	author: string;
	isMine: boolean;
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
	| 'publish-accepted'
	| 'decide'
	| 'suggest'
	| 'send-back'
	| 'undo'
	| 'schedule'
	| 'unschedule'
	| 'resolve'
	| 'remove'
	| 'rename'
	| 'delete';
