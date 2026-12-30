import apiFetch from '@wordpress/api-fetch';
import type { Request, Run, RunContext, RunState, WatchOptions } from './types';
import { wakeUp, watchRun as watch } from './watch-run';

export type { Run, RunContext, RunEvent, RunQuestion, RunState } from './types';
export * from './conversations';

const PATH = '/wp/v2/runs';

const request: Request = ( path, options ) =>
	apiFetch( { path, parse: false, ...options } );

/**
 * Starts a run. The site only does the work while somebody watches it, so call watchRun() next. When nobody does, the
 * site starts it by itself after a moment.
 *
 * @param type               Name of the run type. It needs `show_in_rest`.
 * @param input              What the work is about.
 * @param options            Options.
 * @param options.key        When this is sent twice, the second one returns the first run.
 * @param options.title      What people read in a list.
 * @param options.context    Where the request started.
 * @param options.time_limit How many seconds it may work until a person decides if it goes on. The site has a default and a highest value, so the answer says what it got.
 */
export function startRun< Result = any >(
	type: string,
	input?: unknown,
	options: {
		key?: string;
		title?: string;
		context?: RunContext;
		time_limit?: number;
	} = {}
): Promise< Run< Result > > {
	return apiFetch( {
		path: PATH,
		method: 'POST',
		data: { type, input, ...options },
	} );
}

/**
 * Returns the runs of the current user, the newest first.
 *
 * @param states Only those with one of these states.
 */
export function getRuns( states: RunState[] = [] ): Promise< Run[] > {
	return apiFetch( { path: `${ PATH }?state=${ states.join( ',' ) }` } );
}

/**
 * Watches a run until it is over, live where the host allows it.
 *
 * @param id      ID of the run.
 * @param options Options.
 * @return The run when it is over, or as it was when the signal stopped watching.
 */
export function watchRun< Result = any >(
	id: string,
	options?: WatchOptions
): Promise< Run< Result > | null > {
	return watch( request, id, options );
}

/**
 * Answers a question of a run.
 *
 * @param id       ID of the run.
 * @param question Name of the question.
 * @param answer   The answer.
 */
export async function answerRun(
	id: string,
	question: string,
	answer: unknown
): Promise< Run > {
	const run = await apiFetch< Run >( {
		path: `${ PATH }/${ id }/answer`,
		method: 'POST',
		data: { question, answer },
	} );
	wakeUp( id );
	return run;
}

/**
 * Cancels a run.
 *
 * @param id ID of the run.
 */
export function cancelRun( id: string ): Promise< Run > {
	return apiFetch( { path: `${ PATH }/${ id }`, method: 'DELETE' } );
}
