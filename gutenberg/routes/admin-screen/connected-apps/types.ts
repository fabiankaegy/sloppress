import type { ScreenData } from '@wordpress/routes-admin-app';
import type { ConnectAppData } from '../connect-app/types';

/** An app that can use the account of a person. */
export interface Connection {
	id: number;
	/** The name that the app has given itself. */
	name: string;
	/** Where it is from, and whether that is certain. */
	origin: string;
	person: string;
	/** What it may do. */
	allowed: string[];
	/** The part of the site that it uses. */
	uses: string;
	used: number;
	usedText: string;
	created: number;
	createdText: string;
	/** When it ends, also when the app uses it all the time. */
	ends: number;
	endsText: string;
}

/** What `wp_admin_app_get_connected_apps_screen()` returns. */
export interface ConnectedAppsData extends ScreenData {
	isOn: boolean;
	isSupported: boolean;
	canManage: boolean;
	isEveryone: boolean;
	total: number;
	/** How many connections of everyone work again when it is turned on. */
	stopped: number;
	/** Where the user finds their application passwords. */
	passwordUrl: string;
	connections: Connection[];
	/** How to connect an app, while that is possible. */
	guide: ConnectAppData | null;
}
