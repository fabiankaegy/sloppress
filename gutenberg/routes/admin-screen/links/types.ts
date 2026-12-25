import type { HiddenField } from '../meta-boxes/hidden-fields';
import type { MetaBoxes } from '../meta-boxes/types';

/** What a link has, by the names that the form uses. */
export interface LinkValues {
	name: string;
	url: string;
	description: string;
	isPrivate: boolean;
	target: string;
	/** The relationship, such as `friend met`. */
	rel: string;
	image: string;
	rss: string;
	notes: string;
	rating: string;
}

export interface Category {
	id: number;
	name: string;
	isChecked: boolean;
}

/** What `wp_admin_app_read_link_form()` returns. */
export interface LinkForm {
	type: 'link';
	/** The ID of the link, or 0 for a new one. */
	id: number;
	formId: string;
	fields: HiddenField[];
	values: LinkValues;
	/** Null when a plugin has its own box for them. */
	categories: Category[] | null;
	/** The nonce to add a category. It is empty when the user can not do that. */
	categoryNonce: string;
	deleteUrl: string | null;
	/** Whether a plugin adds something to the box with the button. */
	hasSubmitPart: boolean;
	metaBoxes: MetaBoxes;
}
