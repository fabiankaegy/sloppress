import { store as blockEditorStore } from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { useMemo, useSyncExternalStore } from '@wordpress/element';
import { getContentChecks, subscribe } from './registry';
import type { Block, ContentCheck, FoundProblem, Select } from './types';

interface Result {
	problems: FoundProblem[];
	/** What the check prepared for all blocks. */
	prepared: unknown;
	/** Whether a selector that the check called returns something else now. */
	hasChanged: () => boolean;
}

/** The last result of each check, for each block. A block is a new object when it changes. */
const results = new WeakMap< ContentCheck, WeakMap< Block, Result > >();
const failed = new WeakSet< ContentCheck >();

/**
 * Runs a function of a check. One that throws does not run again, so that it
 * can't break the editor or fill the console.
 *
 * @param check    The check.
 * @param callback Runs it.
 * @return What the callback returns, if anything.
 */
function run< T >( check: ContentCheck, callback: () => T ): T | undefined {
	if ( failed.has( check ) ) {
		return undefined;
	}
	try {
		return callback();
	} catch ( error ) {
		failed.add( check );
		window.console.error( `The check "${ check.name }" failed.`, error );
		return undefined;
	}
}

/**
 * Remembers what selectors return, to find out later whether that changed.
 *
 * @param select The `select` function.
 * @return A `select` function to use, and a function that tells whether a result changed.
 */
function trackSelectors( select: Select ) {
	const calls: ( () => boolean )[] = [];
	const trackedSelect = ( ( store: any ) =>
		new Proxy( select( store ) as Record< string, any >, {
			get: ( selectors, name: string ) =>
				typeof selectors[ name ] !== 'function'
					? selectors[ name ]
					: ( ...args: unknown[] ) => {
							const value = selectors[ name ]( ...args );
							calls.push(
								() => selectors[ name ]( ...args ) !== value
							);
							return value;
						},
		} ) ) as Select;
	return {
		select: trackedSelect,
		hasChanged: () => calls.some( ( isDifferent ) => isDifferent() ),
	};
}

/**
 * Returns what a check finds in a block. It only runs again when the block changed, or
 * something that the check read.
 *
 * @param check    The check.
 * @param block    The block.
 * @param select   The `select` function.
 * @param prepared What the check prepared for all blocks.
 * @return The problems.
 */
function checkBlock(
	check: ContentCheck,
	block: Block,
	select: Select,
	prepared: unknown
): FoundProblem[] {
	if ( ! results.has( check ) ) {
		results.set( check, new WeakMap() );
	}
	const known = results.get( check )!;
	let result = known.get( block );
	if ( ! result || result.prepared !== prepared || result.hasChanged() ) {
		const tracked = trackSelectors( select );
		const found = run( check, () => check.check( block, tracked.select ) );
		result = {
			problems: [ found || [] ].flat().map( ( problem, index ) => ( {
				...problem,
				key: `${ block.clientId }/${ check.name }/${ index }`,
				clientId: block.clientId,
				check,
			} ) ),
			prepared,
			hasChanged: tracked.hasChanged,
		};
		known.set( block, result );
	}
	return result.problems;
}

/**
 * Returns the problems that the checks find, in the order of the blocks. Blocks
 * that nobody can change here have none, such as those of a synced pattern.
 *
 * @param select The `select` function.
 * @param checks The checks.
 * @return The problems.
 */
export function findProblems(
	select: Select,
	checks: readonly ContentCheck[]
): FoundProblem[] {
	const { getBlock, getBlockEditingMode, getClientIdsWithDescendants } =
		select( blockEditorStore );
	const blocks = getClientIdsWithDescendants()
		.map( ( clientId ) => getBlock( clientId ) )
		.filter( Boolean ) as Block[];
	const prepared = checks.map( ( check ) =>
		run( check, () => check.prepare?.( blocks, select ) )
	);
	return blocks.flatMap( ( block ) => {
		const problems = checks.flatMap( ( check, index ) =>
			! check.blockTypes || check.blockTypes.includes( block.name )
				? checkBlock( check, block, select, prepared[ index ] )
				: []
		);
		return problems.length &&
			getBlockEditingMode( block.clientId ) !== 'disabled'
			? problems
			: [];
	} );
}

/**
 * Returns the current problems of the content.
 *
 * @return The problems. They stay the same object until one changes.
 */
export default function useContentProblems(): FoundProblem[] {
	const checks = useSyncExternalStore( subscribe, getContentChecks );
	const selectProblems = useMemo( () => {
		let problems: FoundProblem[] = [];
		let current = '[]';
		return ( select: Select ) => {
			const found = findProblems( select, checks );
			// A check that ran again returns new objects, usually for the same problems.
			const next = JSON.stringify( found );
			if ( next !== current ) {
				problems = found;
				current = next;
			}
			return problems;
		};
	}, [ checks ] );
	return useSelect( selectProblems, [ selectProblems ] );
}
