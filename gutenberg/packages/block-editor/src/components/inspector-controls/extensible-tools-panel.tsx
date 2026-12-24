import { __experimentalToolsPanelItem as ToolsPanelItem } from '@wordpress/components';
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
import { controlsByPanel, getPanelKey } from './registry';
import type {
	ExtensibleToolsPanelProps,
	RegisteredInspectorControl,
	ToolsPanelElement,
} from './types';

type Attributes = Record< string, unknown >;

interface BlockToolsPanelProps {
	name?: string;
	panel: ToolsPanelElement;
}

function PanelWithControls( {
	controls,
	clientId,
	panel,
}: Pick< ExtensibleToolsPanelProps, 'clientId' | 'panel' > & {
	controls: RegisteredInspectorControl[];
} ) {
	const { children, panelId, resetAll } = panel.props;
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

	if ( ! visibleControls.length && ! Children.toArray( children ).length ) {
		return null;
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

	const renderControls = ( controlsToRender: RegisteredInspectorControl[] ) =>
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
						{ /* A broken control must not take the block with it. */ }
						<BlockCrashBoundary fallback={ () => null }>
							<control.edit
								attributes={ attributes! }
								setAttributes={ setAttributes }
								clientId={ clientId }
							/>
						</BlockCrashBoundary>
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
		renderControls( visibleControls.filter( ( { order } ) => order < 0 ) ),
		children,
		renderControls( visibleControls.filter( ( { order } ) => order >= 0 ) )
	);
}

/**
 * Adds the controls that plugins registered to a `ToolsPanel`.
 *
 * @param props           Component props.
 * @param props.name      Name of the panel.
 * @param props.blockName Name of the block that the panel belongs to.
 * @param props.clientId  Client ID of that block.
 * @param props.panel     The `ToolsPanel` element.
 */
export default function ExtensibleToolsPanel( {
	name,
	blockName,
	clientId,
	panel,
}: ExtensibleToolsPanelProps ) {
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

	return Children.toArray( panel.props.children ).length ? panel : null;
}

function BlockToolsPanel( { name, panel }: BlockToolsPanelProps ) {
	const { clientId, name: blockName } = useBlockEditContext();
	// Most blocks have one panel with this label, so it needs no name.
	const panelName =
		name ?? ( panel.props.label === __( 'Settings' ) && 'settings' );

	return panelName ? (
		<ExtensibleToolsPanel
			name={ panelName }
			blockName={ blockName }
			clientId={ clientId! }
			panel={ panel }
		/>
	) : (
		panel
	);
}

/**
 * Extends the `ToolsPanel`s in a block's `InspectorControls`.
 *
 * @param panel The `ToolsPanel` element.
 * @param name  Name of the panel, if it has one.
 */
export const extendBlockToolsPanel = (
	panel: ToolsPanelElement,
	name?: string
) => <BlockToolsPanel name={ name } panel={ panel } />;
