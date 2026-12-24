/** A name and a value of a form. */
export type FormField = [ string, string ];

/** A version of WordPress to update to. */
export interface CoreUpdate {
	id: string;
	/** HTML. */
	texts: string[];
	url: string;
	fields: FormField[];
	/** The label of the button. Null when the version does not work here. */
	submit: string | null;
	isMain: boolean;
	/** The button that hides the version, or brings it back. */
	toggle: { name: string; label: string } | null;
	/** HTML. */
	hint: string | null;
}

export interface CoreUpdates {
	status: 'latest' | 'available' | 'development';
	title: string;
	/** HTML that says to make a backup. */
	warning: string | null;
	offers: CoreUpdate[];
	/** HTML about the maintenance mode, or about the current version. */
	note: string | null;
	hidden: CoreUpdate[];
	autoUpdates: {
		next: string | null;
		status: string;
		change: { label: string; url: string } | null;
		/** Whether plugins add something, in the part `auto-updates`. */
		isMore: boolean;
	};
}

export interface Update {
	/** The file of a plugin, the folder of a theme, or the ID of a translation. */
	id: string;
	/** The name in the requests of the script for updates. */
	slug: string | null;
	name: string;
	/** What it is, for a translation. */
	description: string;
	version: string;
	newVersion: string;
	image: string;
	canUpdate: boolean;
	isSelected: boolean;
	/** Why it does not work here. HTML. */
	problem: string | null;
	/** What else to know about it. HTML. */
	notes: string[];
	/** When it updates itself. */
	autoUpdate: string | null;
	/** What its author says about the update. */
	notice: string | null;
	detailsUrl: string | null;
	detailsLabel: string | null;
	/** The name of the part with what plugins print for it. */
	part: string | null;
}

export interface UpdateList {
	url: string;
	fields: FormField[];
	items: Update[];
}

export type UpdateType = 'plugins' | 'themes' | 'translations';

/** What `wp_admin_app_read_updates_screen()` returns. The user can not update what is null. */
export interface Updates extends Record< UpdateType, UpdateList | null > {
	type: 'updates';
	version: string;
	checkUrl: string;
	core: CoreUpdates | null;
}

/** What `wp_admin_app_read_installation()` returns. */
export interface Installation {
	type: 'installation';
	/** `question` when the user has to decide. */
	status: 'done' | 'failed' | 'question';
	/** The result, or what the question is about. */
	title: string;
	/** What WordPress did before. HTML. */
	steps: string[];
	actions: {
		label: string;
		/** The label for screen readers. */
		name: string;
		url: string;
		isPrimary: boolean;
		/** Whether the link changes something. */
		isChange: boolean;
		/** Whether the link replaces what is installed. */
		isReplacing: boolean;
	}[];
	/** What to say when the uploaded file is gone. */
	expired: string | null;
}
