import type { ScreenData } from '@wordpress/routes-admin-app';

/** What an ability does. */
export type Effect = 'read' | 'change' | 'live' | 'delete';

/** What happens when an agent wants to use an ability, from open to closed. */
export const ANSWERS = [ 'allow', 'ask', 'review', 'off' ] as const;
export type Answer = ( typeof ANSWERS )[ number ];

/** What a group of abilities can have. */
export interface Choice {
	id: string;
	label: string;
	/** For a list. */
	short: string;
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

/** Whose agents it is about. */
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

/** Why an agent can use an ability or not. */
export interface Explanation {
	label: string;
	access: Answer;
	reason: string;
}

/** What `wp_admin_app_get_agents_screen()` returns. */
export interface AgentsData extends ScreenData {
	people: Person[];
	choices: Choice[];
	groups: Group[];
	abilities: Ability[];
	/** The screen that lists the connected apps and ends their connections, when there is one. */
	appsUrl: string;
	/** Who is open, as `getKey()` returns it. */
	open: string | null;
}
