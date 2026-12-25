import { __, _x } from '@wordpress/i18n';

/** A question about the person that a link is to. The answers are words of XFN. */
export interface Group {
	id: string;
	label: string;
	/** Whether only one of the answers can be right. */
	isExclusive?: boolean;
	choices: { word: string; label: string }[];
}

/** The word for another address of the author of the site, which rules out all others. */
export const ME = 'me';

export const getGroups = (): Group[] => [
	{
		id: 'friendship',
		label: __( 'Friendship' ),
		isExclusive: true,
		choices: [
			{ word: 'contact', label: __( 'Contact' ) },
			{ word: 'acquaintance', label: __( 'Acquaintance' ) },
			{ word: 'friend', label: __( 'Friend' ) },
		],
	},
	{
		id: 'physical',
		label: __( 'Physical' ),
		choices: [ { word: 'met', label: __( 'Met in person' ) } ],
	},
	{
		id: 'professional',
		label: __( 'Professional' ),
		choices: [
			{ word: 'co-worker', label: __( 'Co-worker' ) },
			{ word: 'colleague', label: __( 'Colleague' ) },
		],
	},
	{
		id: 'geographical',
		label: __( 'Geographical' ),
		isExclusive: true,
		choices: [
			{ word: 'co-resident', label: __( 'Co-resident' ) },
			{ word: 'neighbor', label: __( 'Neighbor' ) },
		],
	},
	{
		id: 'family',
		label: __( 'Family' ),
		isExclusive: true,
		choices: [
			{ word: 'child', label: __( 'Child' ) },
			{ word: 'kin', label: __( 'Kin' ) },
			{ word: 'parent', label: __( 'Parent' ) },
			{ word: 'sibling', label: __( 'Sibling' ) },
			{ word: 'spouse', label: __( 'Spouse' ) },
		],
	},
	{
		id: 'romantic',
		label: __( 'Romantic' ),
		choices: [
			{ word: 'muse', label: __( 'Muse' ) },
			{ word: 'crush', label: __( 'Crush' ) },
			{ word: 'date', label: _x( 'Date', 'Type of relation' ) },
			{ word: 'sweetheart', label: __( 'Sweetheart' ) },
		],
	},
];

export const getWords = ( rel: string ) => rel.split( /\s+/ ).filter( Boolean );

/**
 * Changes a relationship.
 *
 * @param rel  The words, with spaces between them.
 * @param word The word that someone clicked.
 * @param isOn Whether it is right.
 * @return The words. Those that are not from XFN, such as `nofollow`, stay.
 */
export function changeRel( rel: string, word: string, isOn: boolean ) {
	const groups = getGroups();
	const ruledOut =
		word === ME
			? groups.flatMap( ( { choices } ) => choices )
			: ( groups.find(
					( { isExclusive, choices } ) =>
						isExclusive &&
						choices.some( ( choice ) => choice.word === word )
				)?.choices ?? [] );
	const words = getWords( rel ).filter(
		( other ) =>
			other !== word &&
			! ( isOn && ruledOut.some( ( choice ) => choice.word === other ) )
	);
	return ( isOn ? [ ...words, word ] : words ).join( ' ' );
}
