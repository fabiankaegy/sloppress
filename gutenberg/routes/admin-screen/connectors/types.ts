import type { ConnectorConfig } from '../../../packages/connectors/src/types';
import type { Screen } from '../types';

/** The plugin that a connector needs. */
export interface ConnectorPlugin {
	file: string;
	slug: string;
	name: string;
	state: 'install' | 'activate' | 'active';
	canActivate: boolean;
}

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
export interface ConnectorUse {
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
export type ConnectorsData = Screen & {
	connectors: Connector[];
	uses: ConnectorUse[];
	/** The ID of the connector whose panel is open at the start. */
	open: string;
	/** Why the last login did not work. */
	loginProblem: string;
	/** The plugin that uses the AI connectors, while there is something to do for it. */
	aiPlugin: ConnectorPlugin | null;
	canInstall: boolean;
	installProblem: string | null;
	searchUrl: string | null;
};
