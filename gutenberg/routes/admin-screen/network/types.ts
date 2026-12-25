/** What one user has on one site. */
export interface UserContent {
	/** The name of the site, or an empty string when there is only one. */
	site: string;
	/** The name of the field that says what happens to the content. */
	name: string;
	/** The name of the field with the user who takes over. */
	userName: string;
	users: { value: string; label: string }[];
}

/** See `wp_admin_app_read_user_deletion()`. */
export interface UserDeletion {
	type: 'user-deletion';
	url: string;
	/** The text of the button. Empty when there is nobody to delete. */
	label: string;
	/** What the form always sends. */
	fields: [ string, string ][];
	users: {
		name: string;
		detail: string;
		image: string;
		/** Such as that there is no content, or that this user stays. */
		note: string;
		contents: UserContent[];
	}[];
}

/** See `wp_admin_app_read_network_upgrade()`. */
export interface NetworkUpgrade {
	type: 'network-upgrade';
	/** Whether the files of WordPress are newer than the databases. */
	isNeeded: boolean;
	/** Whether this is the answer to a step. */
	isRunning: boolean;
	total: number;
	done: number;
	/** The addresses of the sites that the last step updated. */
	sites: string[];
	/** The URL of the next step, or an empty string. */
	next: string;
}

/** See `wp_admin_app_read_network_setup()`. */
export interface NetworkSetup {
	type: 'network-setup';
	/** HTML. */
	intro: string[];
	steps: {
		parts: ( { html: string } | { label: string; code: string } )[];
	}[];
	/** HTML. */
	outro: string[];
}

export type NetworkTool = UserDeletion | NetworkUpgrade | NetworkSetup;
