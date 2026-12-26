import type { ScreenData } from '@wordpress/routes-admin-app';

/** What an ability does. */
export type Effect = 'read' | 'change' | 'live' | 'delete' | 'person' | 'always';

/** What happens when an app wants to use an ability, from open to closed. */
export const ANSWERS = [ 'allow', 'ask', 'review', 'off' ] as const;
export type Answer = ( typeof ANSWERS )[ number ];

/** What a group of abilities can have. */
export interface Choice {
	id: string;
	label: string;
	/** For a list. */
	short: string;
	/** What is not clear from the label. Can be empty. */
	hint: string;
	answers: Record< Effect, Answer >;
}

export interface Group {
	id: string;
	label: string;
}

export interface Ability {
	name: string;
	label: string;
	/** The group that lists it. */
	group: string;
	category: string;
	/** When it does something different, such as for a draft or a template. The only case has no label. */
	cases: { label: string; effects: Effect[]; group: string }[];
	/** Whether it says what it does. */
	isDeclared: boolean;
}

/** What somebody has chosen. What is missing is the default. */
export interface Settings {
	groups: Record< string, string >;
	abilities: Record< string, Answer >;
}

/** Changes of the settings. Null takes a choice away. */
export interface Edits {
	groups: Record< string, string | null >;
	abilities: Record< string, Answer | null >;
}

/** Whose apps it is about. */
export interface Person {
	scope: 'everyone' | 'roles' | 'apps';
	id: string;
	name: string;
	section: string;
	about: string;
	settings: Settings;
	/**
	 * The choice when nobody made one. Everyone has two, for administrators and for all others. An app has none, because
	 * the role of the person decides.
	 */
	defaults: string[];
	/** The abilities that the role can not use in WordPress, as `name:group`. */
	cannot: string[];
}

/** Why an app can use an ability or not. */
export interface Explanation {
	label: string;
	access: Answer;
	reason: string;
}

/** What `wp_admin_app_get_app_permissions_screen()` returns. */
export interface AppPermissionsData extends ScreenData {
	people: Person[];
	choices: Choice[];
	groups: Group[];
	abilities: Ability[];
	/** The screen that lists the connected apps and ends their connections, when there is one. */
	appsUrl: string;
	/** Where apps are turned on or off, when that is possible. */
	switchUrl: string;
	/** Whether they are off. */
	areAppsOff: boolean;
	/** Who is open, as `getKey()` returns it. */
	open: string | null;
}
