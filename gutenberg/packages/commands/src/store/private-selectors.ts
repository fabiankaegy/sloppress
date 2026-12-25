import type { State } from './types';

/**
 * Returns whether any command loader is currently loading.
 *
 * @param {Object} state State tree.
 *
 * @return {boolean} Whether any loader is loading.
 */
export function isLoading( state: State ) {
	// A loader that unregistered mid-load never reports that it finished.
	return Object.entries( state.loaderStates ).some(
		( [ name, loading ] ) => loading && !! state.commandLoaders[ name ]
	);
}

/**
 * Returns whether someone opened the palette with a click, and not with the keys.
 *
 * @param {Object} state State tree.
 *
 * @return {boolean} Whether it was a click.
 */
export function isOpenedByPointer( state: State ) {
	return state.isOpenedByPointer;
}
