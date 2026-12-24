import type { ComponentProps, ReactElement, ReactNode } from 'react';
import {
	type __experimentalToolsPanel as ToolsPanel,
	__experimentalToolsPanelItem as ToolsPanelItem,
} from '@wordpress/components';
import { useObservableValue } from '@wordpress/compose';
import { useDispatch, useRegistry, useSelect } from '@wordpress/data';
import { Children, cloneElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import BlockCrashBoundary from '../block-list/block-crash-boundary';
import { useBlockEditContext } from '../block-edit/context';
import { store as blockEditorStore } from '../../store';
import {
	isDefaultBlockStyleState,
	useBlockStyleState,
} from '../../hooks/block-style-state';
import {
	applyAttributeChanges,
	getAttributeChanges,
} from '../../utils/multi-selection-attributes';
import {
	PanelBodySection,
	ToolsPanelSection,
} from '../one-column-inspector/section';
import { controlsByPanel, getPanelKey } from './registry';
import type {
	ExtensiblePanelProps,
	RegisteredInspectorControl,
	PanelElement,
} from './types';

type ToolsPanelProps = ComponentProps< typeof ToolsPanel >;

type Attributes = Record< string, unknown >;

interface BlockPanelProps {
	name?: string;
	panel: PanelElement;
}

const isToolsPanel = (
	panel: PanelElement
): panel is ReactElement< ToolsPanelProps > => 'resetAll' in panel.props;

/**
 * Hides a `ToolsPanel` without controls of its own, which is only there for
 * those of plugins.
 *
 * @param panel The panel element.
 */
const withoutControls = ( panel: PanelElement ) =>
	isToolsPanel( panel ) && ! Children.toArray( panel.props.children ).length
		? null
		: panel;

function PanelWithControls( {
	controls,
	clientId,
	panel,
}: Pick< ExtensiblePanelProps, 'clientId' | 'panel' > & {
	controls: RegisteredInspectorControl[];
} ) {
	const registry = useRegistry();
	const { updateBlockAttributes } = useDispatch( blockEditorStore );
	const { getBlockAttributes, getMultiSelectedBlockClientIds } =
		useSelect( blockEditorStore );
	const attributes = useSelect(
		( select ) => select( blockEditorStore ).getBlockAttributes( clientId ),
		[ clientId ]
	);

	const visibleControls = attributes
		? controls.filter(
				( { isVisible } ) => isVisible?.( attributes ) ?? true
			)
		: [];

	if ( ! visibleControls.length ) {
		return withoutControls( panel );
	}

	// The panel shows the first block of a multi-selection, and changes them all.
	const updateBlocks = (
		getUpdate: ( current: Attributes ) => Attributes
	) => {
		const selected = getMultiSelectedBlockClientIds();
		const clientIds = selected.length ? selected : [ clientId ];
		updateBlockAttributes(
			clientIds,
			Object.fromEntries(
				clientIds.map( ( id ) => [
					id,
					getUpdate( getBlockAttributes( id ) ?? {} ),
				] )
			),
			{ uniqueByBlock: true }
		);
	};

	const setAttributes = ( nextAttributes: Attributes ) => {
		const changes = getAttributeChanges(
			getBlockAttributes( clientId ) ?? {},
			nextAttributes
		);
		if ( changes ) {
			updateBlocks( ( current ) =>
				applyAttributeChanges( current, changes )
			);
		}
	};

	const resetControls = ( controlsToReset: RegisteredInspectorControl[] ) =>
		updateBlocks( ( current ) =>
			controlsToReset.reduce< Attributes >(
				( update, { reset } ) => ( {
					...update,
					...reset( { ...current, ...update } ),
				} ),
				{}
			)
		);

	const renderEdit = ( { name, edit: Edit }: RegisteredInspectorControl ) => (
		// A broken control must not take the block with it.
		<BlockCrashBoundary key={ name } fallback={ () => null }>
			<Edit
				attributes={ attributes! }
				setAttributes={ setAttributes }
				clientId={ clientId }
			/>
		</BlockCrashBoundary>
	);

	const before = visibleControls.filter( ( { order } ) => order < 0 );
	const after = visibleControls.filter( ( { order } ) => order >= 0 );

	// A `PanelBody` has no menu that could show or reset a control.
	if ( ! isToolsPanel( panel ) ) {
		const renderControls = (
			controlsToRender: RegisteredInspectorControl[]
		) =>
			controlsToRender.length > 0 && (
				<div className="block-editor-inspector-controls__registered">
					{ controlsToRender.map( renderEdit ) }
				</div>
			);

		return cloneElement(
			panel,
			{},
			renderControls( before ),
			panel.props.children as ReactNode,
			renderControls( after )
		);
	}

	const { children, panelId, resetAll } = panel.props;

	const renderItems = ( controlsToRender: RegisteredInspectorControl[] ) =>
		controlsToRender.length > 0 && (
			// Panels with an inner wrapper make every `div` in them a grid. This
			// one must not be a box, so that the controls join the panel's grid.
			<div style={ { display: 'contents' } }>
				{ controlsToRender.map( ( control ) => (
					<ToolsPanelItem
						key={ control.name }
						label={ control.label }
						hasValue={ () => control.hasValue( attributes! ) }
						onDeselect={ () => resetControls( [ control ] ) }
						isShownByDefault={ control.isShownByDefault }
						panelId={ panelId }
					>
						{ renderEdit( control ) }
					</ToolsPanelItem>
				) ) }
			</div>
		);

	return cloneElement(
		panel,
		{
			resetAll: ( filters ) =>
				// One batch, so that it is also one step to undo.
				registry.batch( () => {
					resetAll( filters );
					resetControls( visibleControls );
				} ),
		},
		renderItems( before ),
		children,
		renderItems( after )
	);
}

/**
 * Adds the controls that plugins registered to a `ToolsPanel` or `PanelBody`.
 *
 * @param props           Component props.
 * @param props.name      Name of the panel.
 * @param props.blockName Name of the block that the panel belongs to.
 * @param props.clientId  Client ID of that block.
 * @param props.panel     The panel element.
 */
export default function ExtensiblePanel( {
	name,
	blockName,
	clientId,
	panel,
}: ExtensiblePanelProps ) {
	const controls = useObservableValue(
		controlsByPanel,
		getPanelKey( blockName, name )
	);
	// Registered controls edit the block, not one of its style states.
	const isDefaultState = isDefaultBlockStyleState( useBlockStyleState() );

	if ( controls?.length && isDefaultState ) {
		return (
			<PanelWithControls
				controls={ controls }
				clientId={ clientId }
				panel={ panel }
			/>
		);
	}

	return withoutControls( panel );
}

function BlockPanel( { name, panel }: BlockPanelProps ) {
	const { clientId, name: blockName } = useBlockEditContext();
	// Most blocks have one panel with this label, so it needs no name.
	const panelName =
		name ??
		( isToolsPanel( panel ) &&
			panel.props.label === __( 'Settings' ) &&
			'settings' );

	const extendedPanel = panelName ? (
		<ExtensiblePanel
			name={ panelName }
			blockName={ blockName }
			clientId={ clientId! }
			panel={ panel }
		/>
	) : (
		panel
	);
	// With one column for all settings, each panel is a section of it.
	return isToolsPanel( panel ) ? (
		<ToolsPanelSection id={ panelName || panel.props.label }>
			{ extendedPanel }
		</ToolsPanelSection>
	) : (
		<PanelBodySection name={ panelName || undefined } panel={ panel }>
			{ ( section ) =>
				panelName
					? cloneElement( extendedPanel, { panel: section } )
					: section
			}
		</PanelBodySection>
	);
}

/**
 * Extends the panels in a block's `InspectorControls`.
 *
 * @param panel The panel element.
 * @param name  Name of the panel, if it has one.
 */
export const extendBlockPanel = ( panel: PanelElement, name?: string ) => (
	<BlockPanel name={ name } panel={ panel } />
);
