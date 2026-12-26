import type { ScreenData } from '@wordpress/routes-admin-app';
import type { ConnectAppData } from '../connect-app/types';

/** An app that can use the account of a person. */
export interface Connection {
	id: number;
	/** Stands for the app, also when several people use it. */
	client: string;
	/** The name that the app has given itself. */
	name: string;
	/** Where it is from, and whether that is certain. */
	origin: string;
	person: string;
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
	/** Where to change the permalinks, when some apps do not find the login because of them. */
	permalinks: string;
	/** The screen with what apps may do. Empty when the user can not open it. */
	limitsUrl: string;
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
