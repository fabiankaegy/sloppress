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
	method: 'api_key' | 'application_password' | 'none';
	setting: string;
	/** Where people find their key. */
	credentialsUrl: string | null;
	keySource: 'env' | 'constant' | 'database' | 'none';
	isConnected: boolean;
	/** The end of the key, or the username. */
	value: string;
	type: string;
	authentication: ConnectorConfig[ 'authentication' ];
}

/** What someone enters: a key, or a username with a password. */
export type Credentials = string | { username: string; password: string };

/** What `wp_admin_app_get_connectors_screen()` returns. */
export type ConnectorsData = Screen & {
	nonce: string;
	connectors: Connector[];
	/** The plugin that uses the AI connectors, while there is something to do for it. */
	aiPlugin: ConnectorPlugin | null;
	canInstall: boolean;
	installProblem: string | null;
	searchUrl: string | null;
};
