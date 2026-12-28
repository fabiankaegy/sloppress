/** What is open while somebody asks. */
export interface Context {
	screen: string;
	type?: string;
	id?: number | string;
	/** Its name, for the person. The server looks it up itself. */
	title: string;
}

export interface PageData {
	id: number;
	title: string;
	/** Such as "Draft". Empty when it is published. */
	status: string;
	viewUrl: string;
	editUrl: string;
	/** A small image that stands for it. Empty without one. */
	image: string;
}

/** An image whose text for people who do not see it changes. */
export interface ChangedImage {
	/** A small version. Empty when it is from another server. */
	url: string;
	old: string;
	new: string;
}

/** The text of one block. See `_wp_get_simple_edits()`. */
export interface SimpleEdit {
	block: string;
	attribute: string;
	/** HTML of a rich text. */
	old: string;
	new: string;
}

export interface ChangeData {
	id: number;
	page: number;
	title: string;
	status: 'waiting' | 'published' | 'edited' | 'declined' | 'undone';
	/** Who decided. */
	details: string;
	reason: string;
	/** What the text does not show, such as a link to another site. */
	warning: string;
	/** Why this person can not publish it. */
	obstacle: string;
	/** Whether spaces change that the words do not show. */
	hasSpaces: boolean;
	isOutdated: boolean;
	/** What the person has seen. */
	version: string;
	canUndo: boolean;
	/** `diff` is the table of `wp_text_diff()`. */
	fields: {
		id: string;
		name: string;
		diff: string;
		/** All of the change, when it is only about the texts of images. */
		images?: ChangedImage[];
	}[];
	/** What can go into the editor as it is: words with simple formats. Empty when there is more to it. */
	edits: SimpleEdit[];
	viewUrl: string;
	/** Where a person can look at all of it. */
	url: string;
}

/** What the server says about a reference. See `wp_resolve_reference()`. */
export type Resolved =
	| { state: 'ready'; kind: 'page'; data: PageData }
	| { state: 'ready'; kind: 'change'; data: ChangeData }
	| { state: 'trash'; kind: string; data: { title: string; since: string } }
	| { state: 'gone' | 'hidden' | 'unknown' };

/** What is open next to the text. */
export interface Thing {
	kind: 'page' | 'change';
	id: string;
}

/** What the server says about the assistant. See `wp_assistant_print_config()`. */
export interface Settings {
	/** Whether an AI is connected. Without one, older requests can still be read. */
	canAsk: boolean;
	/** The page with all requests. */
	pageUrl: string;
	/** Questions to start with. */
	suggestions: string[];
}
