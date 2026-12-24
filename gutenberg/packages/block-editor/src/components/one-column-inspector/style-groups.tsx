import { getBlockSupport } from '@wordpress/blocks';
import {
	Button as WCButton,
	__experimentalUseSlotFills as useSlotFills,
	Icon as WCIcon,
} from '@wordpress/components';
import { useRegistry } from '@wordpress/data';
import { useContext, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { chevronDown, chevronUp } from '@wordpress/icons';
import InspectorControls, {
	InspectorAdvancedControls,
} from '../inspector-controls';
import groups, {
	PrivateInspectorControlsAllowedBlocks,
} from '../inspector-controls/groups';
import AdvancedControls from '../inspector-controls-tabs/advanced-controls-panel';
import PositionControls from '../inspector-controls-tabs/position-controls-panel';
import { store as blockEditorStore } from '../../store';
import { InspectorColumnContext } from './context';

// What people change most. A block that arranges other blocks starts with where
// they are, and every other one with its text.
const ORDER = [ 'typography', 'color', 'background', 'layout', 'dimensions' ];
const CONTAINER_ORDER = [
	'layout',
	'dimensions',
	'background',
	'color',
	'typography',
];

/**
 * Returns the names of the panels for styles, in the order for a type of block.
 * A block can name the ones that come first in its `supports`, for example
 * `"inspector": { "order": [ "dimensions" ] }`.
 *
 * @param blockName
 */
export function getStyleOrder( blockName: string ) {
	const order = getBlockSupport( blockName, 'layout' )
		? CONTAINER_ORDER
		: ORDER;
	const first = getBlockSupport( blockName, [ 'inspector', 'order' ], [] );
	return Array.isArray( first )
		? Array.from(
				new Set( [
					...first.filter( ( name ) => order.includes( name ) ),
					...order,
				] )
			)
		: order;
}

const getLabels = (): Record< string, string > => ( {
	typography: __( 'Typography' ),
	color: __( 'Color' ),
	background: __( 'Background' ),
	layout: __( 'Layout' ),
	dimensions: __( 'Dimensions' ),
	border: __( 'Borders' ),
	filter: _x( 'Filters', 'Name for applying graphical effects' ),
	transform: _x(
		'Transform',
		'Visual transform styles such as rotate, move and scale'
	),
	elements: __( 'Elements' ),
	position: __( 'Position' ),
	bindings: __( 'Attributes' ),
	advanced: __( 'Advanced' ),
} );

// These have a class for the list of colors in them.
const WITH_COLORS = [ 'color', 'background', 'elements' ];

function StyleGroup( { name }: { name: string } ) {
	if ( name === 'position' ) {
		return <PositionControls />;
	}
	if ( name === 'advanced' ) {
		return <AdvancedControls />;
	}
	// These bring their own panel.
	if ( name === 'filter' || name === 'bindings' ) {
		return <InspectorControls.Slot group={ name } />;
	}
	return (
		<InspectorControls.Slot
			group={ name }
			label={ getLabels()[ name ] }
			className={
				WITH_COLORS.includes( name )
					? `${ name }-block-support-panel__inner-wrapper`
					: undefined
			}
		/>
	);
}

// Those that hardly anyone needs, in the order of the inspector.
const RARE = [
	'filter',
	'transform',
	'elements',
	'position',
	'bindings',
	'advanced',
];

type Attributes = Record< string, any >;

// Whether a block has something in a panel that is folded away otherwise.
const HAS_VALUE: Record< string, ( attributes: Attributes ) => boolean > = {
	filter: ( { style } ) => !! style?.color?.duotone,
	transform: ( { style } ) => !! style?.transform,
	elements: ( { style } ) => !! style?.elements,
	position: ( { style } ) => !! style?.position?.type,
	bindings: ( { metadata } ) => !! metadata?.bindings,
	advanced: ( { anchor, className = '' } ) =>
		!! anchor ||
		// The style of a block is in a panel of its own.
		className
			.split( ' ' )
			.some(
				( name: string ) => name && ! name.startsWith( 'is-style-' )
			),
};

/**
 * Returns the names of the rare panels that the block has controls for.
 */
function useRareGroups() {
	const allowedBlocks = useSlotFills(
		PrivateInspectorControlsAllowedBlocks.name
	);
	const fills: Record< string, unknown[] | undefined > = {
		filter: useSlotFills( groups.filter.name ),
		transform: useSlotFills( groups.transform.name ),
		elements: useSlotFills( groups.elements.name ),
		position: useSlotFills( groups.position.name ),
		bindings: useSlotFills( groups.bindings.name ),
		advanced: useSlotFills( InspectorAdvancedControls.slotName ),
	};
	return RARE.filter(
		( name ) =>
			fills[ name ]?.length ||
			( name === 'advanced' && allowedBlocks?.length )
	);
}

/**
 * The panels for how a block looks, and the rest. The rare ones are behind one
 * line at the end, unless they have a value.
 *
 * @param props
 * @param props.hasStyles    Whether to show the styles, and not only the rest.
 * @param props.isFoldOpen
 * @param props.onToggleFold
 */
export default function StyleGroups( {
	hasStyles,
	isFoldOpen,
	onToggleFold,
}: {
	hasStyles: boolean;
	isFoldOpen: boolean;
	onToggleFold: () => void;
} ) {
	const { blockName, clientId, clientIds, isSearching } = useContext(
		InspectorColumnContext
	)!;
	const registry = useRegistry();
	const rare = useRareGroups().filter( ( name ) =>
		clientIds
			? ! [ 'position', 'bindings', 'advanced' ].includes( name )
			: hasStyles || [ 'bindings', 'advanced' ].includes( name )
	);
	// Nothing moves while someone changes the block.
	const [ withValue ] = useState( () => {
		const blocks = registry
			.select( blockEditorStore )
			.getBlocksByClientId( clientIds ?? [ clientId ] );
		return RARE.filter( ( name ) =>
			blocks.some( ( block ) =>
				HAS_VALUE[ name ]( block?.attributes ?? {} )
			)
		);
	} );
	const folded = rare.filter( ( name ) => ! withValue.includes( name ) );
	// One more line would not make it shorter.
	const hasFold = folded.length > 1;
	const labels = getLabels();

	return (
		<>
			{ hasStyles && (
				<>
					{ [ ...getStyleOrder( blockName ), 'border' ].map(
						( name ) => (
							<StyleGroup key={ name } name={ name } />
						)
					) }
					<InspectorControls.Slot group="styles" />
				</>
			) }
			{ rare
				.filter( ( name ) => ! hasFold || withValue.includes( name ) )
				.map( ( name ) => (
					<StyleGroup key={ name } name={ name } />
				) ) }
			{ hasFold && (
				<>
					<div className="block-editor-inspector-fold">
						<WCButton
							__next40pxDefaultSize
							className="block-editor-inspector-section__toggle"
							aria-expanded={ isFoldOpen }
							onClick={ onToggleFold }
						>
							<span>
								{ _x( 'More', 'More settings of a block' ) }
							</span>
							{ ! isFoldOpen && (
								<span className="block-editor-inspector-section__summary">
									{ folded
										.map( ( name ) => labels[ name ] )
										.join( ', ' ) }
								</span>
							) }
							<WCIcon
								icon={ isFoldOpen ? chevronUp : chevronDown }
							/>
						</WCButton>
					</div>
					{ ( isFoldOpen || isSearching ) && (
						<div
							className="block-editor-inspector-fold__content"
							hidden={ ! isFoldOpen }
						>
							{ folded.map( ( name ) => (
								<StyleGroup key={ name } name={ name } />
							) ) }
						</div>
					) }
				</>
			) }
		</>
	);
}
