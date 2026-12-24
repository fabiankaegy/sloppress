/** The request of an application. See `wp_admin_app_read_authorization()`. */
export interface Authorization {
	name: string;
	nameLabel: string;
	appId: string;
	question: string;
	/** Where the password goes, or an empty string when the user enters it. */
	successUrl: string;
	host: string;
	result: string;
	caution: string;
	/** What the user has to confirm before the password goes to another site. */
	confirmation: string;
	userLogin: string;
	siteUrl: string;
	dashboardUrl: string;
	profileUrl: string;
}

export interface Option {
	name: string;
	value: string;
	isEditable: boolean;
}

/** All options. See `wp_admin_app_read_options()`. */
export interface Options {
	nonce: string;
	items: Option[];
}
