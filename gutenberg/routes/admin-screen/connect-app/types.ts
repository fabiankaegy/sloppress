/** A step on the way to connect an app. A button comes before its text, and what someone copies after it. */
export interface ConnectStep {
	text: string;
	link?: { label: string; url: string };
	code?: string;
}

/** An app that people can connect. */
export interface AppToConnect {
	id: string;
	name: string;
	/** Where it runs, in a few words. */
	about: string;
	/** The connector whose logo it has. Can be empty. */
	logo: string;
	/** What someone needs for it, such as a plan. */
	note: string;
	steps: ConnectStep[];
	/** Why it can not get to this site. Empty when it can. */
	problem: '' | 'local' | 'insecure' | 'port';
}

/** What `wp_admin_app_get_connect_app_guide()` returns. */
export interface ConnectAppData {
	/** Empty when nothing on this site is for apps. */
	apps: AppToConnect[];
	current: string;
	/** The newest connection of the user. */
	lastId: number;
	/** What to ask the app first. */
	idea: string;
}

/** What `wp_admin_app_find_new_connection()` returns. */
export interface NewConnection {
	id: number;
	name: string;
	allowed: string[];
}
