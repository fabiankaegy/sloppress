import type { ConnectorConfig } from '../../../packages/connectors/src/types';
import type { ConnectAppData } from '../connect-app/types';
import type { RequestQuestion } from '../request/types';
import type { Screen } from '../types';
import type { Limits } from './limit-types';

/** Somebody who has connected something. */
export interface ConnectedBy {
	name: string;
	/** Empty when the site shows none. */
	avatar: string;
}

/** An app that can use the account of a person. */
export interface Connection {
	id: number;
	/** Stands for the app, also when several people use it. */
	client: string;
	/** The name that the app has given itself. */
	name: string;
	/** The connector whose logo it has, when WordPress has checked where the app is from. */
	logo: string;
	/** Where it is from, and whether that is certain. */
	origin: string;
	person: ConnectedBy;
	isMine: boolean;
	/** The roles of the person. */
	roles: string[];
	/** What it can not do at all, see `Apps`. Only for administrators. */
	profile: string | null;
	/** The most that it does with content. See `wp_get_app_access_summary()`. */
	level: 'live' | 'draft' | 'review' | 'ask' | 'read' | 'none';
	/** What it does on its own, with the rights of the person and the limits of the site. */
	allowed: string[];
	/** What a person has to agree to first. */
	asks: string[];
	/** Which limits of the site make it less, as sentences. */
	limits: string[];
	/** The part of the site that it uses. */
	uses: string;
	used: number;
	usedText: string;
	createdText: string;
	/** When it ends, if nobody uses it until then. */
	endsText: string;
	/** What it changed last. Null when that was nothing in the last 30 days. */
	last: { text: string; time: string } | null;
	/** What waits for the current user. */
	questions: {
		id: string;
		questions: Record< string, RequestQuestion >;
	}[];
}

/** What `wp_admin_app_get_apps_of_connections()` returns. */
export interface Apps {
	isOn: boolean;
	isSupported: boolean;
	/** Where to change the permalinks, when some apps do not find the login because of them. */
	permalinks: string;
	/** How many connections there are. The list has the newest ones. */
	total: number;
	/** Where the user finds their application passwords. Empty when there are none. */
	passwordUrl: string;
	connections: Connection[];
	/** Abilities that an app can not use, as `name:group`, and those of them that the person can not use either. */
	profiles: Record< string, { cannot: string[]; person: string[] } >;
	/** How to connect an app, while that is possible. */
	guide: ConnectAppData | null;
}

/** A post, a term or a setting that an app changed. */
export interface ChangedItem {
	/** Empty when the user can not see it. */
	title: string;
	kind: string;
	action: 'create' | 'update' | 'trash' | 'delete';
	url: string;
}

/** Everything that one request of an app changed. */
export interface Change {
	id: string;
	day: string;
	time: string;
	items: ChangedItem[];
	/** How many more items there are. */
	more: number;
	/** Sentences about what nobody can take back. */
	notes: string[];
	isUndone: boolean;
	canUndo: boolean;
}

export interface Changes {
	changes: Change[];
	hasMore: boolean;
}

/** The plugin that a connector needs. */
export interface ConnectorPlugin {
	file: string;
	slug: string;
	name: string;
	state: 'install' | 'activate' | 'active';
	canActivate: boolean;
}

/** A service that the site can use. */
export interface Connector {
	id: string;
	/** What it goes by in JavaScript. */
	slug: string;
	name: string;
	description: string;
	logoUrl: string | null;
	plugin: ConnectorPlugin | null;
	/** How it signs in. One of a plugin can also have something else. */
	method: 'api_key' | 'application_password' | 'none' | 'oauth';
	setting: string;
	/** Where people find their key. */
	credentialsUrl: string | null;
	keySource: 'env' | 'constant' | 'database' | 'none';
	isConnected: boolean;
	/** Who entered the key. Null when nobody knows. */
	person: ConnectedBy | null;
	/** When. Empty when nobody knows. */
	connected: string;
	/** When WordPress noticed that the service does not take the key. */
	failed: string;
	/** The end of the key, or the username. */
	value: string;
	type: string;
	authentication: ConnectorConfig[ 'authentication' ];
	/** For one that answers for its service. WordPress keeps its key, and knows if the service answers. */
	service?: {
		/** See `wp_get_connector_state()`. */
		state:
			| 'none'
			| 'connected'
			| 'unchecked'
			| 'refused'
			| 'changed'
			| 'unreadable'
			| 'paused';
		/** What is wrong. */
		reason: string;
		account: string;
		/** When it was checked, such as "2 hours ago". */
		checked: string;
		/** Whether that is too long ago. */
		isOld: boolean;
		/** What the service calls its key. */
		keyLabel: string;
		/** How to get one. */
		help: string;
		/** Whether the key is a file. */
		isFile: boolean;
		/** For a service where people log in, and not enter a key. */
		login: {
			/** Where the login starts. Empty while there is no app. */
			url: string;
			/** What the service has to know to send people back. */
			redirectUrl: string;
			appId: string;
			appSource: 'none' | 'constant' | 'database' | 'plugin' | 'service';
			isForPeople: boolean;
		} | null;
		/** What someone has to know before connecting it. */
		warnings: string[];
	};
}

/** Something that the site does with another service. */
export interface ServiceUse {
	name: string;
	label: string;
	description: string;
	/** What to say when there is no service for it. */
	needed: string;
	/** The IDs of all connectors that can do it. */
	possible: string[];
	/** The ID of the one that it has. */
	connector: string | null;
	/** The ID of the one that someone chose, also when it is not connected anymore. */
	chosen: string;
	/** Why it has none: see `wp_get_connector_of_use()`. */
	problem: '' | 'none' | 'choose' | 'gone';
	/** Whether a person chooses it each time, and not here. */
	asksPerson: boolean;
}

/** What someone enters: a key, or a username with a password. */
export type Credentials = string | { username: string; password: string };

/** What `wp_admin_app_get_connectors_screen()` returns. */
export interface Services {
	connectors: Connector[];
	/** What the site does with services. */
	uses: ServiceUse[];
	/** The ID of the service that someone has just logged in at. */
	open: string;
	/** Why that login did not work. */
	loginProblem: string;
	/** The plugin that uses the AI connectors, while there is something to do for it. */
	aiPlugin: ConnectorPlugin | null;
	canInstall: boolean;
	installProblem: string | null;
	searchUrl: string | null;
}

/** What `wp_admin_app_get_connections_screen()` returns. */
export type ConnectionsData = Screen & {
	canManage: boolean;
	/** The address of the list. */
	url: string;
	/** What is next to the list. See `wp_get_connections_url()`. */
	open: string;
	/** The connection that the page is about, or 0 for the list. */
	app: number;
	apps: Apps;
	/** Null for people who can not change them. */
	limits: Limits | null;
	services: Services | null;
	/** What the app of the page has changed. Null when it is gone. */
	changes?: Changes | null;
};
