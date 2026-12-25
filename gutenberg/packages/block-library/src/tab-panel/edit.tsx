import {
	useBlockProps,
	useInnerBlocksProps,
	store as blockEditorStore,
} from '@wordpress/block-editor';
import { useSelect, useDispatch } from '@wordpress/data';
import { useContext, useEffect } from '@wordpress/element';
import type { BlockEditProps } from '@wordpress/blocks';
import { TabsFormContext } from '../tabs/display-as';
import AccordionItem from './accordion-item';
import Controls from './controls';
import type { TabsAttributes } from '../tabs/types';
import type { TabPanelAttributes } from './types';

export default function Edit( {
	attributes,
	clientId,
	isSelected,
	setAttributes,
}: BlockEditProps< TabPanelAttributes > ) {
	const {
		activeTabIndex,
		editorActiveTabIndex,
		blockIndex,
		hasInnerBlocksSelected,
		tabsClientId,
		tabCount,
	} = useSelect(
		( select ) => {
			const {
				getBlockRootClientId,
				getBlockIndex,
				hasSelectedInnerBlock,
				getBlockAttributes,
				getBlockCount,
			} = select( blockEditorStore );

			// Get the tab-panel parent first
			const tabPanelsClientId = getBlockRootClientId( clientId );
			// Then get the tabs parent
			const _tabsClientId = getBlockRootClientId( tabPanelsClientId! );

			// Read the active tab indices directly from the tabs block.
			const tabsAttributes = ( getBlockAttributes( _tabsClientId! ) ??
				{} ) as Partial< TabsAttributes >;

			// Get data about this instance of core/tab.
			const _blockIndex = getBlockIndex( clientId );
			const _hasInnerBlocksSelected = hasSelectedInnerBlock(
				clientId,
				true
			);

			return {
				activeTabIndex: tabsAttributes.activeTabIndex,
				editorActiveTabIndex: tabsAttributes.editorActiveTabIndex,
				blockIndex: _blockIndex,
				hasInnerBlocksSelected: _hasInnerBlocksSelected,
				tabsClientId: _tabsClientId,
				tabCount: getBlockCount( tabPanelsClientId! ),
			};
		},
		[ clientId ]
	);

	// Fall back to the first tab when the index points past the last tab,
	// matching the front end.
	const activeIndex = editorActiveTabIndex ?? activeTabIndex!;
	const effectiveActiveIndex = activeIndex < tabCount ? activeIndex : 0;

	const { updateBlockAttributes, __unstableMarkNextChangeAsNotPersistent } =
		useDispatch( blockEditorStore );

	// Sync editorActiveTabIndex when this tab is selected directly
	useEffect( () => {
		// Only update if this tab is selected and not already the active index
		const isTabSelected = isSelected || hasInnerBlocksSelected;
		if (
			isTabSelected &&
			tabsClientId &&
			effectiveActiveIndex !== blockIndex
		) {
			// Mark as non-persistent so it doesn't add to undo history
			__unstableMarkNextChangeAsNotPersistent();
			updateBlockAttributes( tabsClientId, {
				editorActiveTabIndex: blockIndex,
			} );
		}
	}, [
		isSelected,
		hasInnerBlocksSelected,
		tabsClientId,
		effectiveActiveIndex,
		blockIndex,
		updateBlockAttributes,
		__unstableMarkNextChangeAsNotPersistent,
	] );

	// Determine if this is the currently active tab (for editor visibility)
	const isActiveTab = effectiveActiveIndex === blockIndex;

	// Determine if this is the default tab (for the "Default Tab" toggle in controls)
	const isDefaultTab = activeTabIndex === blockIndex;

	// Visible when selected, containing the selection, or the active tab.
	const isSelectedTab = isSelected || hasInnerBlocksSelected || isActiveTab;

	const isAccordion = useContext( TabsFormContext ) === 'accordion';
	const blockProps = useBlockProps( {
		hidden: ! isSelectedTab && ! isAccordion,
		tabIndex: isSelectedTab ? 0 : -1,
	} );

	const innerBlocksProps = useInnerBlocksProps(
		isAccordion ? {} : blockProps,
		{}
	);
	const controls = (
		<Controls
			tabsClientId={ tabsClientId }
			blockIndex={ blockIndex }
			isDefaultTab={ isDefaultTab }
		/>
	);

	if ( isAccordion ) {
		return (
			<AccordionItem
				blockProps={ blockProps }
				panelProps={ {
					...innerBlocksProps,
					children: isSelectedTab && innerBlocksProps.children,
				} }
				tabsClientId={ tabsClientId }
				blockIndex={ blockIndex }
				isOpen={ isSelectedTab }
				label={ attributes.label }
				onChange={ ( label ) => setAttributes( { label } ) }
			>
				{ controls }
			</AccordionItem>
		);
	}

	return (
		<section { ...innerBlocksProps }>
			{ controls }
			{ isSelectedTab && innerBlocksProps.children }
		</section>
	);
}
