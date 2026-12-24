import type { HiddenField } from '../meta-boxes/hidden-fields';

export interface Site {
	id: number;
	name: string;
	/** Without the protocol. */
	address: string;
	/** Null when a plugin adds something else, which is in the part `links-` and the ID. */
	links: { label: string; url: string }[] | null;
}

export interface MySites {
	type: 'my-sites';
	sites: Site[];
	fields: HiddenField[];
	/** The ID of the primary site. Null when there is nothing to choose. */
	primary: number | null;
	/** Whether a plugin adds settings. */
	canSave: boolean;
}

export interface DeleteSite {
	type: 'delete-site';
	site: string;
	address: string;
	texts: string[];
	/** Whether the email is on its way. */
	isSent: boolean;
	fields: HiddenField[];
	confirmation: string;
	button: string;
}
