import { default as useCommandContext } from './hooks/use-command-context';
import { getRecents, rememberRecent } from './utils/recents';
import { lock } from './lock-unlock';

/**
 * @private
 */
export const privateApis = {};
lock( privateApis, {
	useCommandContext,
	getRecents,
	rememberRecent,
} );
