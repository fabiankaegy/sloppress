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

/** Which of two choices to offer when both do the same in a group. The first one says it best. */
const PREFERRED = [ 'off', 'read', 'ask', 'change', 'all', 'draft', 'review' ];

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
 * What a choice means for the abilities of a group.
 * @param choice
 * @param abilities
 */
const getMeaning = ( choice: Choice, abilities: Ability[] ) =>
	abilities
		.flatMap( ( { cases } ) => cases )
		.map( ( { effects } ) => getAnswer( choice, effects ) )
		.join();

/**
 * Returns the choices that make a difference in a group. For example, a group that only reads has no question before a
 * change.
 *
 * @param choices   All choices.
 * @param group     The name of the group.
 * @param abilities The abilities in the group.
 */
export function getOptions(
	choices: Choice[],
	group: string,
	abilities: Ability[]
): Choice[] {
	// Only content can hold a proposal.
	const possible = choices.filter(
		( { id } ) => id !== 'review' || group === 'content'
	);
	if ( ! abilities.length ) {
		return possible;
	}
	const byMeaning = new Map< string, Choice >();
	for ( const choice of [ ...possible ].sort(
		( a, b ) => PREFERRED.indexOf( a.id ) - PREFERRED.indexOf( b.id )
	) ) {
		const meaning = getMeaning( choice, abilities );
		if ( ! byMeaning.has( meaning ) ) {
			byMeaning.set( meaning, choice );
		}
	}
	const kept = [ ...byMeaning.values() ];
	return possible.filter( ( choice ) => kept.includes( choice ) );
}

/**
 * Returns the option with the same meaning, because the choice itself may not be one of them.
 * @param choice
 * @param options
 * @param abilities
 */
export const getSameOption = (
	choice: Choice,
	options: Choice[],
	abilities: Ability[]
): Choice =>
	options.find(
		( option ) =>
			getMeaning( option, abilities ) === getMeaning( choice, abilities )
	) ?? choice;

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

/**
 * What a group has when somebody has no choice for it. Null when that depends on the role or the app.
 * @param person
 * @param group
 * @param everyone
 * @param choices
 */
export function getInherited(
	person: Person,
	group: string,
	everyone: Settings,
	choices: Choice[]
): Choice | null {
	const id =
		person.scope === 'roles'
			? ( everyone.groups[ group ] ?? person.default )
			: null;
	return choices.find( ( choice ) => choice.id === id ) ?? null;
}

/**
 * The sentence for a choice, and the groups that have it.
 *
 * @param id     The name of the choice.
 * @param groups The names of the groups, as a list in the language of the user.
 */
function getSentence( id: string, groups: string ): string {
	switch ( id ) {
		case 'change-unseen':
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__(
					'%s: they can read and make changes. They ask before they delete.'
				),
				groups
			);
		case 'off':
			/* translators: %s: List of groups, such as "content and media". */
			return sprintf( __( '%s: they can not do anything.' ), groups );
		case 'read':
			/* translators: %s: List of groups, such as "content and media". */
			return sprintf( __( '%s: they can only read.' ), groups );
		case 'ask':
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__( '%s: they can read, and ask before each change.' ),
				groups
			);
		case 'review':
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__(
					'%s: they can read and change drafts. A person has to publish changes that visitors see.'
				),
				groups
			);
		case 'draft':
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__(
					'%s: they can read and make changes. They ask before visitors see one, and before they delete.'
				),
				groups
			);
		case 'change':
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__(
					'%s: they can read and make changes, also to what visitors see. They ask before they delete.'
				),
				groups
			);
		default:
			return sprintf(
				/* translators: %s: List of groups, such as "content and media". */
				__( '%s: they can do everything without asking.' ),
				groups
			);
	}
}

/**
 * Says in words what agents of somebody can do.
 *
 * @param rows The groups, each with its choice and the abilities that somebody can use.
 */
export function getSummary(
	rows: { group: Group; choice: Choice; abilities: Ability[] }[]
): string[] {
	const byChoice = new Map< string, string[] >();
	for ( const { group, choice, abilities } of rows ) {
		const isSeen = abilities.some( ( { cases } ) =>
			cases.some( ( { effects } ) => effects.includes( 'live' ) )
		);
		const id =
			choice.id === 'change' && ! isSeen ? 'change-unseen' : choice.id;
		byChoice.set( id, [ ...( byChoice.get( id ) ?? [] ), group.label ] );
	}
	const list = new Intl.ListFormat(
		document.documentElement.lang || undefined
	);
	return Array.from( byChoice, ( [ id, labels ] ) =>
		getSentence( id, list.format( labels ) )
	);
}
