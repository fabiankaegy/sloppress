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

/** A group, with what somebody has in it. */
export interface GroupState {
	group: Group;
	/** What the person can use, with only the cases of this group. */
	usable: Ability[];
	/** Whether the role has rights for any of it. */
	isUsable: boolean;
	options: Choice[];
	/** The own choice. */
	chosen?: Choice;
	/** What counts without an own choice: nothing for an app, and one for administrators and one for others for everyone. */
	inherited: Choice[];
}

const isReadOnly = ( { cases }: Ability ) =>
	cases.every( ( { effects } ) => effects.join() === 'read' );

export function getGroupState(
	person: Person,
	settings: Settings,
	everyone: Settings,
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
	const options = getOptions( choices, group.id, usable );
	const find = ( id: string ) => {
		const choice = choices.find( ( item ) => item.id === id );
		return choice ? [ getSameOption( choice, options, usable ) ] : [];
	};
	const forRoles =
		person.scope === 'roles' && everyone.groups[ group.id ]
			? [ everyone.groups[ group.id ] ]
			: person.defaults;
	return {
		group,
		usable,
		isUsable: ! all.length || usable.length > 0,
		options,
		chosen: find( settings.groups[ group.id ] )[ 0 ],
		inherited: [ ...new Set( forRoles.flatMap( find ) ) ],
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
				/* translators: 1: What agents of administrators can do. 2: What agents of others can do. */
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
 * @param states The groups, with what somebody has in them.
 */
export function getSummary( states: GroupState[] ): string[] {
	const byChoice = new Map< string, string[] >();
	const add = ( choice: Choice, label: string, usable: Ability[] ) => {
		const isSeen = usable.some( ( { cases } ) =>
			cases.some( ( { effects } ) => effects.includes( 'live' ) )
		);
		const id =
			choice.id === 'change' && ! isSeen ? 'change-unseen' : choice.id;
		byChoice.set( id, [ ...( byChoice.get( id ) ?? [] ), label ] );
	};
	for ( const { group, usable, chosen, inherited } of states ) {
		const current = chosen ? [ chosen ] : inherited;
		if ( ! usable.length || ! current.length ) {
			continue;
		}
		if ( current.length === 1 ) {
			add( current[ 0 ], group.label, usable );
			continue;
		}
		add(
			current[ 0 ],
			/* translators: %s: Name of a group, such as "Content". */
			sprintf( __( '%s, for administrators' ), group.label ),
			usable
		);
		add(
			current[ 1 ],
			/* translators: %s: Name of a group, such as "Content". */
			sprintf( __( '%s, for all others' ), group.label ),
			usable
		);
	}
	const list = new Intl.ListFormat(
		document.documentElement.lang || undefined
	);
	return Array.from( byChoice, ( [ id, labels ] ) =>
		getSentence( id, list.format( labels ) )
	);
}
