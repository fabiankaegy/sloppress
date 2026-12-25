import {
	useBlockProps,
	useInnerBlocksProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { useContext } from '@wordpress/element';
import type { BlockEditProps } from '@wordpress/blocks';
import { TabsFormContext } from '../tabs/display-as';
import TabToolbarControls from '../tabs/tab-toolbar-controls';

export default function Edit( {
	clientId,
}: BlockEditProps< Record< string, unknown > > ) {
	const isAccordion = useContext( TabsFormContext ) === 'accordion';
	const blockProps = useBlockProps( {
		className: isAccordion
			? 'wp-block-accordion is-layout-flow wp-block-accordion-is-layout-flow'
			: undefined,
	} );

	const innerBlocksProps = useInnerBlocksProps( blockProps, {
		templateLock: false,
		renderAppender: false, // Appender handled by individual tab blocks
	} );

	// Get the parent tabs block clientId
	const tabsClientId = useSelect(
		( select ) =>
			select( blockEditorStore ).getBlockRootClientId( clientId ),
		[ clientId ]
	);

	return (
		<>
			<TabToolbarControls tabsClientId={ tabsClientId } />
			<div { ...innerBlocksProps } />
		</>
	);
}
