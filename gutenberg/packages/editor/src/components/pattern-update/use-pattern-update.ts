import { parse, type Block } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { privateApis as patternsPrivateApis } from '@wordpress/patterns';
import { unlock } from '../../lock-unlock';
import { store as editorStore } from '../../store';
import { PATTERN_POST_TYPE } from '../../store/constants';

const { getPatternChanges } = unlock( patternsPrivateApis );

interface PatternUpdateData {
	version: string;
	previous: string;
	content: string;
}

export interface PatternUpdate {
	/** Identifies the update. */
	version: string;
	/** What the original had when the site changed the pattern. */
	previous: Block[];
	/** What the original has now. */
	next: Block[];
}

/**
 * Returns the new version of the original, if a theme or a plugin ships the pattern that
 * is open and the site changed it.
 *
 * @return The update, or nothing if there is none, or if someone decided about it.
 */
export default function usePatternUpdate(): PatternUpdate | undefined {
	const data = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentPostAttribute, getPostEdits } =
			select( editorStore );
		if ( getCurrentPostType() !== PATTERN_POST_TYPE ) {
			return undefined;
		}
		const update = getCurrentPostAttribute( 'update' ) as
			PatternUpdateData | null | undefined;
		const { update_version: decided } = getPostEdits() as {
			update_version?: string;
		};
		return update?.version === decided ? undefined : update;
	}, [] );

	return useMemo( () => {
		if ( ! data ) {
			return undefined;
		}
		const previous = parse( data.previous );
		const next = parse( data.content );
		// The file can look the same with other white space in it.
		return getPatternChanges( previous, next, previous ).length
			? { version: data.version, previous, next }
			: undefined;
	}, [ data ] );
}
