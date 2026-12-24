import type { AdminScreenState, ScreenData } from '@wordpress/routes-admin-app';

/** The IDs of the widgets in each of the four contexts of the meta boxes. */
export type Columns = string[][];

export interface Widget {
	/** The ID of the meta box, such as `dashboard_activity`. */
	id: string;
	title: string;
	/** The classes that plugins add to the box. */
	classes: string;
	/** Whether the app draws it. Otherwise its markup is in `parts`. */
	hasComponent: boolean;
	/** Whether it has settings. Their markup is in `parts`, too. */
	hasControl: boolean;
	canMove: boolean;
	/** For the component. */
	data: any;
}

export interface WelcomeData {
	version: string;
	/** An SVG. */
	background: string;
	isBlockTheme: boolean;
	customizeUrl: string | null;
}

/** What `WP_Admin_App_Dashboard::get_data()` returns. */
export interface Dashboard {
	/** The ID of the screen, such as `dashboard-network`. */
	page: string;
	/** The URL of the admin of the site, with a slash at the end. */
	adminUrl: string;
	columns: Columns;
	closed: string[];
	hidden: string[];
	widgets: Record< string, Widget >;
	/** The widget whose settings the URL opens. */
	configured: string;
	/** The welcome panel, when the user can see one. Without a `panel`, it is one of a plugin. */
	welcome: { isShown: boolean; panel: WelcomeData | null } | null;
	nonces: Record<
		'boxes' | 'order' | 'welcome' | 'reply' | 'events',
		string
	>;
}

export interface DashboardData extends ScreenData {
	dashboard: Dashboard;
}

export interface Comment {
	id: number;
	type: string;
	status: 'approved' | 'unapproved' | 'spam' | 'trash' | 'deleted';
	author: string;
	avatar: string | null;
	excerpt: string;
	date: string;
	post: { id: number; title: string; href: string } | null;
	href: string;
	/** For the requests that change it, when the user can do that. */
	nonces: { approve: string; delete: string } | null;
	/** The names of the row actions that the app has buttons for. */
	actions: string[];
	/** The markup of those of plugins. */
	extraActions: string[];
}

export type CommentCounts = Record<
	'all' | 'moderated' | 'approved' | 'spam' | 'trash',
	number
>;

export interface ActivityPost {
	id: number;
	title: string;
	href: string;
	date: string;
}

export interface ActivityData {
	future: ActivityPost[];
	published: ActivityPost[];
	/** More than show, for when the user removes some. */
	comments: Comment[];
	commentCount: number;
	/** The author of a reply. */
	user: { author: string; avatar: string | null };
	counts: CommentCounts | null;
}

export interface GlanceData {
	items: {
		type: string;
		count: number;
		label: string;
		href: string | null;
	}[];
	comments: { approved: number; moderated: number } | null;
	/** The markup of the items of plugins. */
	extra: string[];
	/** The markup of the version. */
	version: string;
	privacy: { title: string; text: string } | null;
}

export interface Draft {
	id: number;
	title: string;
	href: string;
	date: string;
	excerpt: string;
}

export interface CommunityEvent {
	type: string;
	title: string;
	url: string;
	location: { location: string };
	start_unix_timestamp: number;
	end_unix_timestamp: number;
}

export interface Events {
	location: { description?: string; ip?: string } | false;
	events: CommunityEvent[];
	error?: string;
}

/** What the components of the widgets share. */
export interface WidgetProps< Data > {
	data: Data;
	admin: AdminScreenState;
	dashboard: Dashboard;
}
