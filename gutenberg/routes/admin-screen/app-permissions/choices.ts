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
} from './types';

/** The ID for all apps that have no choice of their own. */
export const OTHER_APPS = '*';

/** The ID for the AI features of the site, which are no connected app. */
export const SITE_AI = 'site-ai';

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
	/** What counts without an own choice: nothing for an app, and one for administrators and one for others for everyone. */
	inherited: Choice[];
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
	const find = ( id: string ) => {
		const choice = choices.find( ( item ) => item.id === id );
		return choice ? [ choice ] : [];
	};
	// A choice for everyone, or for all other apps, comes before the default.
	const isFallback =
		person.scope === 'everyone' ||
		person.id === OTHER_APPS ||
		person.id === SITE_AI;
	const own = isFallback ? undefined : fallback.groups[ group.id ];
	const inherited = own ? [ own ] : person.defaults;
	return {
		group,
		usable,
		isUsable: ! all.length || usable.length > 0,
		hasChanges: changes.length > 0,
		isReadOnly:
			changes.length > 0 &&
			! usable.some( ( ability ) => changes.includes( ability ) ),
		// Only content can hold a proposal.
		options: choices.filter(
			( { id } ) => id !== 'review' || group.id === 'content'
		),
		chosen: find( settings.groups[ group.id ] )[ 0 ],
		inherited: [ ...new Set( inherited.flatMap( find ) ) ],
	};
}

/**
 * Says something once, or for administrators and for others when it is different for them.
 *
 * @param texts One text, or two in this order.
 */
export const joinForRoles = ( texts: string[] ): string =>
	texts.length === 2 && texts[ 0 ] !== texts[ 1 ]
		? sprintf(
				/* translators: 1: What the apps of administrators can do. 2: What the apps of others can do. */
				__( 'Administrators: %1$s · Others: %2$s' ),
				texts[ 0 ],
				texts[ 1 ]
			)
		: ( texts[ 0 ] ?? '' );

/**
 * What a group has without an own choice, for its field.
 * @param inherited
 */
export const getInheritedText = ( inherited: Choice[] ): string =>
	inherited.length > 1
		? joinForRoles( inherited.map( ( { short } ) => short ) )
		: ( inherited[ 0 ]?.label ?? '' );

/**
 * What happens to an ability without an exception of its own.
 *
 * @param ability       The ability, with the cases of the group.
 * @param ability.cases
 * @param current       What counts for the group.
 * @param limit         The exception for everyone, which is a limit for all roles.
 * @param answers       The names of the answers.
 */
export const getAbilityText = (
	{ cases }: Ability,
	current: Choice[],
	limit: Answer | undefined,
	answers: Record< Answer, string >
): string =>
	joinForRoles(
		current.map( ( choice ) => {
			const texts = cases.map( ( { label, effects } ) => {
				const answer = getAnswer( choice, effects );
				return {
					label,
					answer: answers[
						limit &&
						ANSWERS.indexOf( limit ) > ANSWERS.indexOf( answer )
							? limit
							: answer
					],
				};
			} );
			return texts.every( ( { answer } ) => answer === texts[ 0 ].answer )
				? texts[ 0 ].answer
				: texts
						.map( ( { label, answer } ) =>
							/* translators: 1: What changes, such as "A draft". 2: What happens, such as "Ask first". */
							sprintf( __( '%1$s: %2$s' ), label, answer )
						)
						.join( ' · ' );
		} )
	);
