import type { ScreenData } from '@wordpress/routes-admin-app';

/** Something on the site that the request changed, as it is now. */
export interface ChangedItem {
	action: 'create' | 'update' | 'trash' | 'delete';
	title: string;
	/** What it is, such as "Page". */
	kind: string;
	/** Such as "Draft", so that it is clear whether visitors see it. */
	status: string;
	url: string;
	/** For visitors. */
	view: string;
	is_gone: boolean;
	/** Nothing can take it back, such as a new user. */
	is_final: boolean;
}

/** A field of a question, as the `properties` of a JSON schema. */
export interface QuestionField {
	type?: string;
	title?: string;
	description?: string;
	enum?: string[];
	/** Likely answers. */
	examples?: string[];
}

/** What a question is about, without the question. See `WP_Ability::get_question_parts()`. */
export interface QuestionParts {
	item: string;
	/** What is different. Each text can be empty. */
	changes: { label: string; from: string; to: string }[];
	/** What else a person has to know. */
	notes: string;
}

/** One of several things that a question is about. */
export interface QuestionItem {
	id: string;
	message: string;
	/** The same without the question, when that is above all lines. */
	parts?: QuestionParts | null;
}

/** What waits for the person. See `wp_ask_person()` and `WP_Run::ask()`. */
export interface RequestQuestion {
	message: string;
	/** Who asks. Only shows with `parts`, because the message says it too. */
	asker?: string;
	/** Of several things, this is only the heading. */
	parts?: ( Partial< QuestionParts > & { heading: string } ) | null;
	/** What a yes means. */
	note?: string;
	/** What the button says that agrees, such as "Publish". */
	button?: string;
	/** What to fill in. Without it, the person agrees to something. */
	fields?: Record< string, QuestionField >;
	required?: string[];
	/** Whether agreeing destroys something. */
	is_destructive?: boolean;
	is_from_model?: boolean;
	/** The work goes on meanwhile. */
	is_early?: boolean;
	/** What the model says that is not done. */
	missing?: string;
	/** What the person agrees to with one answer. Each one can be left out. */
	items?: QuestionItem[];
	schema?: { type?: string };
}

export interface Decision {
	message: string;
	is_fact: boolean;
	is_yes: boolean;
	text: string;
	person: string;
	time: string;
}

/** See `wp_get_request()` in PHP. Dates are texts here. */
export interface RequestData {
	id: string;
	is_mine: boolean;
	title: string;
	person: string;
	state:
		'queued' | 'running' | 'waiting' | 'completed' | 'failed' | 'canceled';
	created: string;
	ended: string;
	items: ChangedItem[];
	hidden: number;
	is_short: boolean;
	progress: { message?: string; done?: number; total?: number } | null;
	text: string;
	error: string;
	/** What the model says that is not done, when its time was over. */
	missing: string;
	/** Whether it only ended because its time was over. */
	is_stopped: boolean;
	questions: Record< string, RequestQuestion >;
	decisions: Decision[];
	undo: {
		can_undo: boolean;
		is_undone: boolean;
		cannot_undo: string[];
		/** Titles of what visitors can see again after it. */
		publishes: string[];
	} | null;
}

export interface RequestScreenData extends ScreenData {
	request: RequestData | null;
}
