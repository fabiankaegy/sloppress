/** What changed in a field, as `wp_get_revision_ui_diff()` returns it. */
export interface FieldDiff {
	id: string;
	name: string;
	/** HTML. */
	diff: string;
}

export interface Diff {
	/** Both revisions, such as `12:34`. */
	id: string;
	fields: FieldDiff[] | false;
}

export interface Revision {
	id: number;
	/** The index in the list of authors. */
	author: number;
	date: string;
	timeAgo: string;
	isAutosave: boolean;
	isCurrent: boolean;
	restoreUrl: string | null;
}

export interface Author {
	name: string;
	/** HTML. */
	avatar: string;
}

export interface Revisions {
	type: 'revisions';
	postId: number;
	editUrl: string | null;
	/** Who else is editing the post. */
	lockedBy: string;
	authors: Author[];
	/** From old to new. */
	revisions: Revision[];
	/** It is 0 for the first revision, which has nothing before it. */
	from: number;
	to: number;
	/** Whether the user picks both revisions. */
	isCompare: boolean;
	diffs: Diff[];
}
