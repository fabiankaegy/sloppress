import type { Field, Form } from '@wordpress/dataviews';
import type { ScreenData } from '@wordpress/routes-admin-app';
import type { FieldModule, KnownItems } from './form-controls';

/** A post as the REST API has it, with raw values. */
export type Values = Record< string, any >;

/** Someone else who is editing the post. */
export interface PostEditor {
	name: string;
	canTakeOver: boolean;
}

/** What the server has for a post. See `wp_admin_app_get_saved_post()`. */
export interface SavedPost {
	item: Values;
	/** Whether nobody has saved it yet. */
	isNew: boolean;
	/** Where visitors see it. */
	link: string | null;
	/** Where the user sees it before it is published. Null when it has no page on the site. */
	previewLink: string | null;
	/** The meta that the user can edit. */
	editableMeta: string[];
	/** After a save, what the controls show for the values. The server can have changed them. */
	knownItems?: KnownItems;
}

/** What `wp_admin_app_get_post_form()` returns. */
export interface PostFormData {
	postType: string;
	id: number;
	saved: SavedPost;
	/** What plugins want to be in a new post. The first save stores it. */
	defaults: Values;
	fields: Field< Values >[];
	form: Form;
	/** What plugins have for the fields in JavaScript. */
	modules: FieldModule[];
	labels: Record<
		| 'name'
		| 'add'
		| 'edit'
		| 'view'
		| 'updated'
		| 'published'
		| 'scheduled'
		| 'reverted',
		string
	>;
	/** The names of the statuses. */
	statuses: Record< string, string >;
	titlePlaceholder: string;
	canPublish: boolean;
	canDelete: boolean;
	editUrl: string;
	/** Moves the post to the trash, and opens the list. */
	trashUrl: string;
	unlockNonce: string;
	lockedBy: PostEditor | null;
}

/** The meta boxes, and what plugins print on the classic screen. See `wp_admin_app_get_post_boxes()`. */
export interface PostBoxes {
	/** The inputs that its request needs. */
	hidden: string;
	/** Above the fields. */
	top: string;
	/** The classic editor, with what plugins print around it. Empty when the post type has no content. */
	content: string;
	/** Below the fields. */
	main: string;
	/** Below the settings. */
	side: string;
	/** The fields that are in the box of a plugin, and not in the form. */
	pluginFields: string[];
	/** Whether a plugin removed or replaced the box with the publish button, so that it has the buttons to save. */
	hasOwnButtons: boolean;
	/** Where the boxes are saved. */
	url: string;
}

/** What `wp_admin_app_get_post_form_screen()` returns. */
export interface PostFormScreenData extends ScreenData {
	listUrl: string;
	/** The boxes. The page has their markup, in `parts`. */
	boxes: Omit<
		PostBoxes,
		'hidden' | 'top' | 'content' | 'main' | 'side'
	> | null;
	form: PostFormData;
}

/** An error of the REST API. */
export interface RestError {
	message?: string;
	data?: {
		param?: string;
		key?: string;
		params?: Record< string, string >;
	};
	additional_errors?: RestError[];
}

export type SaveResult =
	| { lockedBy: PostEditor }
	| {
			saved: SavedPost;
			/** The markup of what a plugin says instead of the usual message. */
			message: string | null;
			error: RestError | null;
			/** Whether the save made a revision, which the values of meta boxes belong to. */
			hasNewRevision: boolean;
	  };

/** What `wp_admin_app_get_saved_post_boxes()` returns. */
export interface SavedBoxes {
	saved: SavedPost;
	boxes: PostBoxes | null;
	/** The markup of the admin notices. Plugins often show them only once. */
	notices: string;
	/** The markup of the message when a plugin has chosen another one while it saved its boxes. */
	message: string | null;
}

/** What `wp_admin_app_preview_post_form()` returns. */
export interface PreviewResult {
	link: string | null;
	error: RestError | null;
}

export interface LockResult {
	/** The time and the user. */
	lock?: string;
	/** What is saved. Someone else may have changed it since the form has loaded. */
	saved?: SavedPost | null;
	lockedBy?: PostEditor;
}
