import type { ScreenData } from '@wordpress/routes-admin-app';

/** What a change does, in one sentence. It is plain text. */
export interface ChangeSummary {
	/** Without a sentence that says it, there are `words`. */
	sentence: {
		before: string;
		old: string;
		new: string;
		after: string;
	} | null;
	/** Such as "2 images". */
	words: string;
}

/** What an app or an AI wants to change, or has changed. */
export interface Change {
	id: string;
	/** The ID of the proposal, or 0. */
	proposal: number;
	/** Whether a person has to decide about it. */
	isWaiting: boolean;
	/** What it is about, such as the title of a page. */
	title: string;
	/** The app, and the person that it works for. */
	from: string;
	/** Why, in the words of the app and in quotes. Can be empty. */
	reason: string;
	/** What to know before deciding, or who has decided. */
	state: string;
	time: number;
	timeAgo: string;
	/** What the page view does not show, such as a script or another site. Can be empty. */
	warning: string;
	/** Why this user can not publish it, such as code that only administrators can save. Can be empty. */
	obstacle: string;
	/** Whether the post has changed since the proposal was made. */
	isOutdated: boolean;
	/** The page, with the changes marked for a proposal that waits. Can be empty. */
	url: string;
	/** What takes it back. An app often needs several calls for one thing. Empty when that is not possible. */
	undo: string[];
}

/** The differences of one field, as a table of WordPress. */
export interface FieldDiff {
	id: string;
	name: string;
	/** Empty when only spaces change. */
	diff: string;
	/** Whether spaces change, which the table does not show. */
	hasSpaces: boolean;
}

export interface OpenProposal {
	id: number;
	/** Stands for the post and the proposal as they are now. A decision only counts for that. */
	version: string;
	/** From what visitors see now to what they would see. */
	changes: FieldDiff[];
	/** What somebody else changed since the proposal was made. */
	since: FieldDiff[];
	viewUrl: string;
	editUrl: string;
	/** What happens to the other proposals for the same post. Can be empty. */
	others: string;
	/** Who has the post open in the editor. */
	lockedBy: string;
}

/** What `wp_admin_app_get_changes_screen()` returns. */
export interface ChangesData extends ScreenData {
	changes: Change[];
	/** By the ID of the proposal, for the first page of the list. */
	summaries: Record< number, ChangeSummary >;
	/** How many changes the list shows at once. */
	perPage: number;
	open: OpenProposal | null;
	/** Why the one in the address does not wait anymore, such as who decided. */
	gone: string;
	/** How many wait. The list only has the newest of them. */
	total: number;
}

/** What `wp_admin_app_undo_changes()` returns. */
export interface UndoAnswer {
	/** What a person has to agree to first, such as that visitors see a page again. */
	question: string;
	message: string;
	/** Whether there was time for all of it. */
	isDone: boolean;
}
