export interface PostTypeLabels {
	item_trashed: string;
	item_reverted_to_draft: string;
	item_published: string;
	item_published_privately: string;
	item_scheduled: string;
	item_updated: string;
	view_item: string;
}

export interface PostTypeObject {
	viewable?: boolean;
	labels?: PostTypeLabels;
}

export interface NoticeAction {
	label: string;
	url?: string;
	openInNewTab?: boolean;
	onClick?: () => void;
}

export interface PostData {
	status?: string;
	type?: string;
	link?: string;
}

export interface SaveSuccessData {
	previousPost: PostData;
	post: PostData;
	postType: PostTypeObject & { labels: PostTypeLabels };
	options?: { isAutosave?: boolean };
	/** Copies the address of the post. Not every browser and site allows it. */
	onCopy?: () => void;
}

export interface SaveError {
	code?: string | number;
	message?: string;
	data?: { status?: number };
}

export interface SaveFailData {
	post: { status?: string };
	edits: { status?: string; [ key: string ]: unknown };
	error: SaveError;
	options?: { isAutosave?: boolean };
	/** Whether there is something to lose when the user closes the page. */
	hasUnsavedChanges?: boolean;
}

export interface TrashFailData {
	error: SaveError;
}

export interface TemplateOrTemplatePart {
	source?: string;
	plugin?: string;
	has_theme_file?: boolean;
}

export interface LocalAutosaveBackup {
	post_title: string;
	content: string;
	excerpt: string;
	time: number;
	[ key: string ]: unknown;
}
