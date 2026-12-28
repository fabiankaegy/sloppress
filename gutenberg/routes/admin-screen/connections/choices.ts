import { __, sprintf } from '@wordpress/i18n';
import {
	ANSWERS,
	type Ability,
	type Answer,
	type Choice,
	type Edits,
	type Effect,
	type Group,
	type Person,
	type Settings,
} from './limit-types';

/** The ID for all apps that have no choice of their own. */
export const OTHER_APPS = '*';

/** The ID for the AI features of the site, which are no connected app. */
export const SITE_AI = 'site-ai';

export const getAnswerLabels = (): Record< Answer, string > => ( {
	allow: __( 'Allowed' ),
	ask: __( 'Ask first' ),
	review: __( 'Only a person' ),
	off: __( 'Off' ),
} );

export const getKey = ( { scope, id }: Pick< Person, 'scope' | 'id' > ) =>
	scope === 'everyone' ? scope : `${ scope }:${ id }`;

/**
 * The strictest answer for everything that an ability does. It is the same as in PHP.
 * @param choice
 * @param effects
 */
export const getAnswer = ( choice: Choice, effects: Effect[] ): Answer =>
	ANSWERS[
		Math.max(
			...effects.map( ( effect ) =>
				ANSWERS.indexOf( choice.answers[ effect ] )
			)
		)
	];

/**
 * The settings with the changes that nobody saved yet.
 * @param settings
 * @param edits
 */
export function applyEdits( settings: Settings, edits: Edits ): Settings {
	const apply = < T >(
		values: Record< string, T >,
		changes: Record< string, T | null >
	) =>
		Object.fromEntries(
			Object.entries( { ...values, ...changes } ).filter(
				( [ , value ] ) => value !== null
			)
		) as Record< string, T >;
	return {
		groups: apply( settings.groups, edits.groups ),
		abilities: apply( settings.abilities, edits.abilities ),
	};
}

/** A group, with what somebody has in it. */
export interface GroupState {
	group: Group;
	/** What the person can use, with only the cases of this group. */
	usable: Ability[];
	/** Whether the role has rights for any of it. */
	isUsable: boolean;
	/** Whether something here changes anything. It can come later, for example with a plugin. */
	hasChanges: boolean;
	/** Whether the role has no rights for what changes something. */
	isReadOnly: boolean;
	options: Choice[];
	/** The own choice. */
	chosen?: Choice;
	/** What counts without an own choice: nothing for an app. */
	inherited?: Choice;
}

const isReadOnly = ( { cases }: Ability ) =>
	cases.every( ( { effects } ) => effects.join() === 'read' );

/**
 * Whether a person decides in every case. No setting changes that, so nobody can choose "Allowed".
 * @param ability
 * @param ability.cases
 */
export const alwaysAsks = ( { cases }: Ability ) =>
	cases.every( ( { effects } ) => effects.includes( 'always' ) );

export function getGroupState(
	person: Person,
	settings: Settings,
	fallback: Settings,
	group: Group,
	choices: Choice[],
	abilities: Ability[]
): GroupState {
	const all = abilities.flatMap( ( ability ) => {
		const cases = ability.cases.filter(
			( item ) => item.group === group.id
		);
		return cases.length ? [ { ...ability, cases } ] : [];
	} );
	const inGroup = all.filter(
		( { name } ) => ! person.cannot.includes( `${ name }:${ group.id }` )
	);
	const usable = [
		...inGroup.filter( ( ability ) => ! isReadOnly( ability ) ),
		...inGroup.filter( isReadOnly ),
	];
	const changes = all.filter( ( ability ) => ! isReadOnly( ability ) );
	// Several choices can mean the same here. For example, a person always decides about users. Then there is only the
	// first of them, and its words are true for the group.
	const cases = changes.flatMap( ( ability ) => ability.cases );
	const getMeaning = ( choice: Choice ) =>
		cases
			.map( ( { effects } ) => getAnswer( choice, effects ) )
			.concat( choice.answers.read )
			.join();
	const possible = choices.filter(
		// Only content has drafts.
		( { id } ) => id !== 'review' || group.id === 'content'
	);
	const options = cases.length
		? possible.filter(
				( choice, index ) =>
					possible.findIndex(
						( item ) => getMeaning( item ) === getMeaning( choice )
					) === index
			)
		: possible;
	const find = ( id?: string ) => {
		const choice = choices.find( ( item ) => item.id === id );
		return (
			choice &&
			( options.find( ( item ) => item.id === id ) ??
				options.find(
					( item ) => getMeaning( item ) === getMeaning( choice )
				) ??
				choice )
		);
	};
	// A choice for everyone, or for all other apps, comes before the default.
	const isFallback =
		person.scope === 'everyone' ||
		person.id === OTHER_APPS ||
		person.id === SITE_AI;
	const own = isFallback ? undefined : fallback.groups[ group.id ];
	return {
		group,
		usable,
		isUsable: ! all.length || usable.length > 0,
		hasChanges: changes.length > 0,
		isReadOnly:
			changes.length > 0 &&
			! usable.some( ( ability ) => changes.includes( ability ) ),
		options,
		chosen: find( settings.groups[ group.id ] ),
		inherited: find( own ?? person.default ),
	};
}

/** Whose limits count together. */
export interface Who {
	/** The roles of the person. Nothing when nobody knows who uses the app. */
	roles?: string[];
	/** The ID of the app. Nothing for the limits of a role or of everyone. */
	client?: string;
}

/**
 * Returns what counts for one case of an ability, with all exceptions. It is the same as in `_wp_get_ability_limit()`, so the
 * screen never says less than what an app can do.
 *
 * @param name         The name of the ability.
 * @param item         The case.
 * @param item.group   The group that it belongs to.
 * @param item.effects What it does.
 * @param who          Whose limits it is about.
 * @param who.roles    The roles of the person.
 * @param who.client   The ID of the app.
 * @param people       Everyone, the roles and the apps.
 * @param choices      What a group can have.
 * @return The answer. Nothing when only the role of the person decides.
 */
export function getEffectiveAnswer(
	name: string,
	{
		group,
		effects,
	}: Pick< Ability[ 'cases' ][ number ], 'group' | 'effects' >,
	{ roles, client }: Who,
	people: Person[],
	choices: Choice[]
): Answer | undefined {
	const get = ( settings?: Settings, fallback?: string ) => {
		const id = settings?.groups[ group ] ?? fallback;
		const choice = choices.find( ( item ) => item.id === id );
		return (
			settings?.abilities[ name ] ??
			( choice && getAnswer( choice, effects ) )
		);
	};
	const find = ( scope: Person[ 'scope' ], id: string ) =>
		people.find( ( item ) => item.scope === scope && item.id === id )
			?.settings;
	const [ everyone ] = people;
	const all: ( Answer | undefined )[] = [];
	if ( roles ) {
		const ofRoles = roles
			.map( ( role ) => get( find( 'roles', role ) ) )
			.filter( ( answer ) => answer !== undefined );
		all.push(
			...( ofRoles.length
				? ofRoles
				: [ get( everyone.settings, everyone.default ) ] )
		);
	}
	if ( client !== undefined ) {
		all.push(
			get( find( 'apps', client ) ) ??
				( client === SITE_AI
					? undefined
					: get( find( 'apps', OTHER_APPS ) ) )
		);
	}
	if ( all.every( ( answer ) => answer === undefined ) ) {
		return undefined;
	}
	all.push( everyone.settings.abilities[ name ] );
	if ( effects.includes( 'always' ) ) {
		all.push( 'ask' );
	}
	return ANSWERS[
		Math.max(
			...all.map( ( answer ) =>
				answer ? ANSWERS.indexOf( answer ) : 0
			)
		)
	];
}

/**
 * Says what happens to an ability.
 *
 * @param ability The ability, with the cases of the group.
 * @param who     Whose limits it is about.
 * @param people  Everyone, the roles and the apps.
 * @param choices What a group can have.
 * @param answers The names of the answers.
 * @return The text. Empty when only the role of the person decides.
 */
export function getAbilityText(
	ability: Ability,
	who: Who,
	people: Person[],
	choices: Choice[],
	answers: Record< Answer, string >
): string {
	const texts = ability.cases.map( ( item ) => {
		const answer = getEffectiveAnswer(
			ability.name,
			item,
			who,
			people,
			choices
		);
		return { label: item.label, answer: answer ? answers[ answer ] : '' };
	} );
	return texts.every( ( { answer } ) => answer === texts[ 0 ].answer )
		? texts[ 0 ].answer
		: texts
				.map( ( { label, answer } ) =>
					/* translators: 1: What changes, such as "A draft". 2: What happens, such as "Ask first". */
					sprintf( __( '%1$s: %2$s' ), label, answer )
				)
				.join( ' · ' );
}

/**
 * Returns the abilities that can do more than the choice for their group says, because of an exception. It does not matter
 * whose exception it is.
 *
 * @param abilities The abilities, with the cases of the group.
 * @param who       Whose limits it is about.
 * @param people    Everyone, the roles and the apps.
 * @param choices   What a group can have.
 */
export function getAbilitiesWithMore(
	abilities: Ability[],
	who: Who,
	people: Person[],
	choices: Choice[]
): Ability[] {
	const withoutExceptions = people.map( ( person ) => ( {
		...person,
		settings: { ...person.settings, abilities: {} },
	} ) );
	const getRank = ( ...args: Parameters< typeof getEffectiveAnswer > ) =>
		ANSWERS.indexOf( getEffectiveAnswer( ...args ) ?? 'off' );
	return abilities.filter( ( { name, cases } ) =>
		cases.some(
			( item ) =>
				getRank( name, item, who, people, choices ) <
				getRank( name, item, who, withoutExceptions, choices )
		)
	);
}

/**
 * Whether visitors would see something without a question that somebody was asked about before.
 *
 * @param abilities All abilities.
 * @param who       Whose limits it is about.
 * @param before    Everyone, the roles and the apps, as they are now.
 * @param after     The same, with the change.
 * @param choices   What a group can have.
 */
export function isOpening(
	abilities: Ability[],
	who: Who,
	before: Person[],
	after: Person[],
	choices: Choice[]
): boolean {
	// Nobody knows who uses the app, so it can be everybody without limits of their own, and each role.
	const whose = who.roles
		? [ who.roles ]
		: [
				[],
				...after
					.filter( ( { scope } ) => scope === 'roles' )
					.map( ( { id } ) => [ id ] ),
			];
	return abilities.some( ( { name, cases } ) =>
		cases.some(
			( item ) =>
				( item.effects.includes( 'live' ) ||
					item.effects.includes( 'delete' ) ) &&
				whose.some( ( roles ) => {
					const [ was, is ] = [ before, after ].map( ( people ) =>
						getEffectiveAnswer(
							name,
							item,
							{ ...who, roles },
							people,
							choices
						)
					);
					return is === 'allow' && was !== 'allow';
				} )
		)
	);
}

/** What a group has for an app that has no choice of its own, or less than its own one. */
export interface Effective {
	/** All that count together. More than one only when none of them is stricter in everything. */
	choices: Choice[];
	/** Whether the role of the person allows less than the choice for the app. */
	isLimited: boolean;
}

/**
 * Returns what counts in a group for the app of a person: the strictest of the role, and the app or all other apps. It is the
 * same as in `_wp_get_ability_limit()`.
 *
 * @param group    The group.
 * @param client   The ID of the app.
 * @param roles    The roles of the person.
 * @param people   Everyone, the roles and the apps.
 * @param choices  What a group can have.
 * @param settings The settings of the app, with changes that are not saved yet.
 */
export function getEffective(
	group: string,
	client: string,
	roles: string[],
	people: Person[],
	choices: Choice[],
	settings?: Settings
): Effective {
	const find = ( scope: Person[ 'scope' ], id: string ) =>
		people.find( ( item ) => item.scope === scope && item.id === id );
	const everyone = people[ 0 ];
	const own =
		( settings ?? find( 'apps', client )?.settings )?.groups[ group ] ??
		find( 'apps', OTHER_APPS )?.settings.groups[ group ];
	const ofRoles = roles
		.map( ( role ) => find( 'roles', role )?.settings.groups[ group ] )
		.filter( ( id ) => id !== undefined );
	const ids = ofRoles.length
		? ofRoles
		: [ everyone.settings.groups[ group ] ?? everyone.default ];
	const get = ( id: string ) => choices.find( ( item ) => item.id === id );
	const isStricter = ( one: Choice, other: Choice ) =>
		( Object.keys( one.answers ) as Effect[] ).every(
			( effect ) =>
				ANSWERS.indexOf( one.answers[ effect ] ) >=
				ANSWERS.indexOf( other.answers[ effect ] )
		);
	const all = Array.from( new Set( own ? [ own, ...ids ] : ids ) )
		.map( get )
		.filter( ( item ) => item !== undefined );
	const counts = all.filter(
		( item ) =>
			! all.some(
				( other ) => other !== item && isStricter( other, item )
			)
	);
	return {
		choices: counts,
		isLimited: !! own && counts.some( ( { id } ) => id !== own ),
	};
}
