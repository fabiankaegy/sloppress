import type { ScreenData } from '@wordpress/routes-admin-app';

/** What an agent wants to change, for the list. */
export interface Proposal {
	id: number;
	/** The title of the post. */
	title: string;
	app: string;
	/** The person that the agent works for. */
	person: string;
	timeAgo: string;
	/** Why, in the words of the app, with its name. Can be empty. */
	reason: string;
	/** What the page view does not show, such as a script. Can be empty. */
	warning: string;
	/** The same for the list. */
	note: string;
	/** Whether it is removed when this user publishes the proposal. */
	isRemoved: boolean;
	/** Whether the post has changed since the proposal was made. */
	isOutdated: boolean;
	/** The page with the changes marked. Empty for a post without the block editor. */
	editorUrl: string;
}

/** The differences of one field, as a table of WordPress. */
export interface FieldDiff {
	id: string;
	name: string;
	diff: string;
}

export interface OpenProposal {
	id: number;
	/** Stands for what the post is now. Publishing only works when it is still the same. */
	version: string;
	/** From what visitors see now to what they would see. */
	changes: FieldDiff[];
	/** What somebody else changed since the proposal was made. */
	since: FieldDiff[];
	viewUrl: string;
	editUrl: string;
	/** Who has the post open in the editor. */
	lockedBy: string;
}

/** What `wp_admin_app_get_proposals_screen()` returns. */
export interface ProposalsData extends ScreenData {
	proposals: Proposal[];
	open: OpenProposal | null;
	/** Whether the one in the address is gone. */
	isMissing: boolean;
}
