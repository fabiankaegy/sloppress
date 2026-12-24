import type { ReactNode } from 'react';
import { createSlotFill } from '@wordpress/components';

const { Fill, Slot } = createSlotFill( 'PluginRevisionInfo' );

/**
 * Renders content below the title in the settings sidebar while somebody looks
 * at the revisions of a post, for example a summary of the changes.
 *
 * @param {Object}          props          Component properties.
 * @param {React.ReactNode} props.children The content.
 *
 * @example
 * ```jsx
 * import { useSelect } from '@wordpress/data';
 * import { PluginRevisionInfo, store as editorStore } from '@wordpress/editor';
 *
 * const RevisionSummary = () => {
 * 	const revisionId = useSelect(
 * 		( select ) => select( editorStore ).getCurrentRevisionId(),
 * 		[]
 * 	);
 * 	return (
 * 		<PluginRevisionInfo>
 * 			<ChangeSummary revisionId={ revisionId } />
 * 		</PluginRevisionInfo>
 * 	);
 * };
 * ```
 *
 * @return The rendered component.
 */
function PluginRevisionInfo( { children }: { children: ReactNode } ) {
	return (
		<Fill>
			<div>{ children }</div>
		</Fill>
	);
}

PluginRevisionInfo.Slot = Slot;

export default PluginRevisionInfo;
