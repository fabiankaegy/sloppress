import { createSlotFill } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { store as preferencesStore } from '@wordpress/preferences';
import type { ReactNode } from 'react';
import BlockStyles from '../block-styles';
import InspectorControls from '../inspector-controls';
import { extendBlockPanel } from '../inspector-controls/extensible-panel';
import { ListViewContentPopover } from '../inspector-controls/list-view-content-popover';
import AdvancedControls from '../inspector-controls-tabs/advanced-controls-panel';
import ContentTab from '../inspector-controls-tabs/content-tab';
import PositionControls from '../inspector-controls-tabs/position-controls-panel';
import { SectionStyleControls } from '../inspector-controls-tabs/styles-tab';
import { TAB_LIST_VIEW } from '../inspector-controls-tabs/utils';
import { store as blockEditorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import { InspectorColumnContext } from './context';
import type { InspectorColumn, Section } from './context';
import { ExtendPanelContext } from './menu';
import SettingsSearch from './settings-search';

export { PanelBodySection, ToolsPanelSection } from './section';

// The search is next to the name of the block.
const { Fill: SearchFill, Slot: SettingsSearchSlot } = createSlotFill(
	'InspectorSettingsSearch'
);
export { SettingsSearchSlot };

const EMPTY = {};

/**
 * Returns whether the settings of blocks are in one column, and not in tabs.
 */
export function useIsOneColumnInspector() {
	return useSelect(
		( select ) =>
			!! select( preferencesStore ).get( 'core', 'oneColumnInspector' ),
		[]
	);
}

/**
 * Opens the panel of the List View that something asked for, which switches the
 * tab otherwise.
 */
function useRequestedListView() {
	const requestedTab = useSelect(
		( select ) =>
			unlock( select( blockEditorStore ) ).getRequestedInspectorTab(),
		[]
	);
	const {
		__unstableSetOpenListViewPanel: setOpenPanel,
		__unstableIncrementListViewExpandRevision: incrementRevision,
		__unstableSetAllListViewPanelsOpen: openAllPanels,
	} = useDispatch( blockEditorStore );
	const { clearRequestedInspectorTab } = unlock(
		useDispatch( blockEditorStore )
	);
	useEffect( () => {
		if ( ! requestedTab ) {
			return;
		}
		if (
			requestedTab.tabName === TAB_LIST_VIEW.name &&
			requestedTab.options?.openPanel
		) {
			setOpenPanel( requestedTab.options.openPanel );
			incrementRevision();
		}
		clearRequestedInspectorTab();
	}, [
		requestedTab,
		setOpenPanel,
		incrementRevision,
		clearRequestedInspectorTab,
	] );
	useEffect( () => {
		openAllPanels();
		incrementRevision();
	}, [ openAllPanels, incrementRevision ] );
}

interface OneColumnInspectorProps {
	blockName: string;
	clientId: string;
	contentClientIds?: string[];
	hasBlockStyles?: boolean;
	isSectionBlock?: boolean;
	/** All selected blocks, if there are several. */
	clientIds?: string[];
	/** Other panels, for a state such as hover. */
	children?: ReactNode;
}

/**
 * All settings of a block below each other, always in the same order: what it
 * says, how it behaves, how it looks, and the rest. Every panel is a section
 * that opens and closes, no matter where it comes from.
 *
 * @param props
 * @param props.blockName
 * @param props.clientId
 * @param props.contentClientIds
 * @param props.hasBlockStyles
 * @param props.isSectionBlock
 * @param props.clientIds
 * @param props.children
 */
export default function OneColumnInspector( {
	blockName,
	clientId,
	contentClientIds,
	hasBlockStyles,
	isSectionBlock,
	clientIds,
	children,
}: OneColumnInspectorProps ) {
	const listViewRef = useRef< HTMLDivElement >( null );
	const [ isSearching, setIsSearching ] = useState( false );
	const [ sections ] = useState( () => new Map< string, Section >() );
	useRequestedListView();

	const openSections = useSelect(
		( select ) => {
			const all = select( preferencesStore ).get(
				'core',
				'inspectorSections'
			) as Record< string, Record< string, boolean > > | undefined;
			return all?.[ blockName ] ?? EMPTY;
		},
		[ blockName ]
	);
	const { set } = useDispatch( preferencesStore );
	const { get } = useSelect( preferencesStore );
	const setIsOpen = useCallback(
		( id: string, isOpen: boolean ) => {
			const all = get( 'core', 'inspectorSections' ) as
				Record< string, Record< string, boolean > > | undefined;
			set( 'core', 'inspectorSections', {
				...all,
				[ blockName ]: { ...all?.[ blockName ], [ id ]: isOpen },
			} );
		},
		[ blockName, get, set ]
	);
	const registerSection = useCallback(
		( section: Section ) => {
			sections.set( section.id, section );
			return () => {
				if ( sections.get( section.id ) === section ) {
					sections.delete( section.id );
				}
			};
		},
		[ sections ]
	);

	const isStyleState = !! children;
	const column = useMemo< InspectorColumn >(
		() => ( {
			clientId,
			clientIds,
			blockName,
			isSection: isSectionBlock,
			isStyleState,
			openSections,
			setIsOpen,
			isSearching,
			registerSection,
		} ),
		[
			clientId,
			clientIds,
			blockName,
			isSectionBlock,
			isStyleState,
			openSections,
			setIsOpen,
			isSearching,
			registerSection,
		]
	);
	const contentColumn = useMemo(
		() => ( { ...column, isContent: true } ),
		[ column ]
	);

	const isMultiple = !! clientIds;
	const showsStyles = ! isSectionBlock || blockName === 'core/template-part';

	return (
		<InspectorColumnContext.Provider value={ column }>
			<ExtendPanelContext.Provider value={ extendBlockPanel }>
				<div className="block-editor-one-column-inspector">
					<SearchFill>
						<SettingsSearch
							sections={ sections }
							onToggle={ setIsSearching }
						/>
					</SearchFill>
					{ children ?? (
						<>
							<ContentTab contentClientIds={ contentClientIds } />
							<InspectorColumnContext.Provider
								value={ contentColumn }
							>
								<InspectorControls.Slot group="content" />
							</InspectorColumnContext.Provider>
							<InspectorControls.Slot
								group="list"
								ref={ listViewRef }
							/>
							<ListViewContentPopover
								listViewRef={ listViewRef }
							/>
							<InspectorControls.Slot />
							{ hasBlockStyles && ! isMultiple && (
								<BlockStyles clientId={ clientId } />
							) }
							{ ! showsStyles && (
								<SectionStyleControls
									blockName={ blockName }
									clientId={ clientId }
									contentClientIds={ contentClientIds ?? [] }
								/>
							) }
							{ showsStyles && (
								<>
									<InspectorControls.Slot
										group="typography"
										label={ __( 'Typography' ) }
									/>
									<InspectorControls.Slot
										group="color"
										label={ __( 'Color' ) }
										className="color-block-support-panel__inner-wrapper"
									/>
									<InspectorControls.Slot
										group="background"
										label={ __( 'Background' ) }
										className="background-block-support-panel__inner-wrapper"
									/>
									<InspectorControls.Slot group="filter" />
									<InspectorControls.Slot
										group="layout"
										label={ __( 'Layout' ) }
									/>
									<InspectorControls.Slot
										group="dimensions"
										label={ __( 'Dimensions' ) }
									/>
									<InspectorControls.Slot
										group="border"
										label={ __( 'Borders' ) }
									/>
									<InspectorControls.Slot
										group="transform"
										label={ _x(
											'Transform',
											'Visual transform styles such as rotate, move and scale'
										) }
									/>
									<InspectorControls.Slot
										group="elements"
										label={ __( 'Elements' ) }
										className="elements-block-support-panel__inner-wrapper"
									/>
									{ ! isMultiple && <PositionControls /> }
									<InspectorControls.Slot group="styles" />
								</>
							) }
							{ ! isMultiple && (
								<InspectorControls.Slot group="bindings" />
							) }
							{ ! isMultiple && <AdvancedControls /> }
						</>
					) }
				</div>
			</ExtendPanelContext.Provider>
		</InspectorColumnContext.Provider>
	);
}
