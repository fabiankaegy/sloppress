import type { Revision } from './types';

/** The revisions that show, as places in the list. Without `isCompare`, `from` is the one before `to`. */
export interface Selection {
	/** It is -1 when there is nothing before the first one. */
	from: number;
	to: number;
	isCompare: boolean;
}

/** How many differences load ahead on each side. */
const AHEAD = 8;

/**
 * Shows a revision next to the one before it.
 *
 * @param to The place of the revision.
 */
export const selectOne = ( to: number ): Selection => ( {
	from: to - 1,
	to,
	isCompare: false,
} );

/**
 * Changes one of two revisions. The older one is always `from`, so the other one makes room.
 *
 * @param selection The selection.
 * @param side      Which one changes.
 * @param index     Its new place.
 * @param count     The number of revisions.
 */
export function selectSide(
	selection: Selection,
	side: 'from' | 'to',
	index: number,
	count: number
): Selection {
	if ( side === 'from' ) {
		const from = Math.min( index, count - 2 );
		return {
			from,
			to: Math.max( selection.to, from + 1 ),
			isCompare: true,
		};
	}
	const to = Math.max( index, 1 );
	return { from: Math.min( selection.from, to - 1 ), to, isCompare: true };
}

/**
 * Lets the user pick both revisions, or only one again.
 *
 * @param selection    The selection.
 * @param selection.to
 * @param isCompare    Whether to pick both.
 */
export const setCompare = (
	{ to }: Selection,
	isCompare: boolean
): Selection =>
	isCompare
		? { from: Math.max( to, 1 ) - 1, to: Math.max( to, 1 ), isCompare }
		: selectOne( to );

/**
 * Returns the name of a difference, which is also what the ajax action gets.
 *
 * @param revisions      The revisions.
 * @param selection      The selection.
 * @param selection.from
 * @param selection.to
 */
export const getPair = (
	revisions: Revision[],
	{ from, to }: Selection
): string => `${ revisions[ from ]?.id ?? 0 }:${ revisions[ to ].id }`;

/**
 * Returns the differences that the user can ask for next, with the closest ones first.
 *
 * @param revisions The revisions.
 * @param selection What shows now.
 */
export function getPairsAhead(
	revisions: Revision[],
	selection: Selection
): string[] {
	const pairs = [];
	for ( let step = 1; step <= AHEAD; step++ ) {
		for ( const offset of [ -step, step ] ) {
			const next = selection.isCompare
				? [
						{ ...selection, to: selection.to + offset },
						{ ...selection, from: selection.from + offset },
					]
				: [ selectOne( selection.to + offset ) ];
			pairs.push(
				...next
					.filter(
						( { from, to } ) =>
							to >= 0 &&
							to < revisions.length &&
							from < to &&
							( from >= 0 || ! selection.isCompare )
					)
					.map( ( pair ) => getPair( revisions, pair ) )
			);
		}
	}
	return pairs;
}
