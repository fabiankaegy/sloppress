import { coreChecks } from './core-checks';
import type { ContentCheck, ContentCheckSettings } from './types';

let checks: readonly ContentCheck[] = coreChecks;
const listeners = new Set< () => void >();

function setChecks( newChecks: readonly ContentCheck[] ) {
	checks = newChecks;
	listeners.forEach( ( listener ) => listener() );
}

export const getContentChecks = () => checks;

export function subscribe( listener: () => void ) {
	listeners.add( listener );
	return () => {
		listeners.delete( listener );
	};
}

/**
 * Adds a check of the content. When it finds a problem, a mark appears next to
 * the block, with the message and the ways to fix it. While someone works on a
 * block, its marks are hidden. The panel before publishing lists all of them.
 *
 * A check never stops anyone from publishing.
 *
 * It runs again for a block when the block changes, or when a selector that it
 * called returns something else. So it should only depend on the block and on
 * `select`. Requests belong in a selector with a resolver, such as
 * `getEntityRecord`.
 *
 * @param name                Unique name of the check, including the namespace
 *                            of the plugin. Registering the same name again
 *                            replaces the check.
 * @param settings            Settings of the check.
 * @param settings.blockTypes Names of the blocks to check. By default, all.
 * @param settings.check      Receives the block and the `select` function, and
 *                            returns a problem, a list of problems, or nothing.
 *                            A problem has a `message`, and optionally `text`
 *                            or a `range` to highlight, and `actions`. An
 *                            action has a `label`, and an `href` or a
 *                            `callback`. The callback receives the block and
 *                            `{ select, dispatch }`, and returns the attributes
 *                            to change. It can also return nothing, and do
 *                            something else.
 * @param settings.edit       Component to fix the problem right there. Receives
 *                            `attributes`, `setAttributes` and `clientId`. It
 *                            goes away as soon as the problem is fixed, so
 *                            call `setAttributes` when the user is done.
 *
 * @example
 * ```js
 * registerContentCheck( 'my-plugin/long-heading', {
 * 	blockTypes: [ 'core/heading' ],
 * 	check: ( { attributes } ) =>
 * 		attributes.content.length > 70 && {
 * 			message: __( 'This heading is longer than 70 characters.' ),
 * 		},
 * } );
 * ```
 */
export function registerContentCheck(
	name: string,
	settings: ContentCheckSettings
) {
	setChecks( [
		...checks.filter( ( check ) => check.name !== name ),
		{ ...settings, name },
	] );
}

/**
 * Removes a check, also one of WordPress: `core/image-file`, `core/image-alt`,
 * `core/button-link`, `core/unpublished-link` or `core/layout`.
 *
 * @param name Name of the check.
 *
 * @example
 * ```js
 * unregisterContentCheck( 'core/image-alt' );
 * ```
 */
export function unregisterContentCheck( name: string ) {
	setChecks( checks.filter( ( check ) => check.name !== name ) );
}
