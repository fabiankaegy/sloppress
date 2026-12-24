import { observableMap } from '@wordpress/compose';
import { addFilter, removeFilter } from '@wordpress/hooks';
import type {
	InspectorControlSettings,
	RegisteredInspectorControl,
} from './types';

const controlsByName = new Map< string, RegisteredInspectorControl >();

/**
 * The registered controls in display order, by block type and panel. A panel
 * only observes its own entry, so blocks without extra controls do no work.
 */
export const controlsByPanel = observableMap<
	string,
	RegisteredInspectorControl[]
>();

export const getPanelKey = ( blockType: string | null, panel: string ) =>
	`${ blockType }/${ panel }`;

/**
 * Adds a control to an inspector panel of other blocks.
 *
 * A panel is identified by the `name` of its `ToolsPanel` or `PanelBody`. The
 * control appears next to the block's own controls. In a `ToolsPanel`, it is also
 * in the options menu. A `PanelBody` has no menu, and always shows it.
 *
 * @param name                      Unique name of the control, including the
 *                                  namespace of the plugin. Registering the
 *                                  same name again replaces the control.
 * @param settings                  Settings of the control.
 * @param settings.blockTypes       Names of the blocks to add the control to.
 * @param settings.panel            Name of the panel, for example `settings`.
 * @param settings.label            Label in the options menu of the panel. It
 *                                  must be unique in the panel.
 * @param settings.edit             Component that renders the control. Receives
 *                                  `attributes`, `setAttributes` and `clientId`.
 * @param settings.attributes       Attributes that the control adds to the
 *                                  blocks, in the format of `block.json`.
 * @param settings.hasValue         Receives the attributes, and returns whether
 *                                  the control has a value. By default, whether
 *                                  one of `settings.attributes` is not at its
 *                                  default.
 * @param settings.reset            Receives the attributes, and returns the
 *                                  ones to update to clear the value. By
 *                                  default, the defaults of
 *                                  `settings.attributes`.
 * @param settings.isShownByDefault Whether to show the control when it has no
 *                                  value. Default false.
 * @param settings.isVisible        Receives the attributes, and returns whether
 *                                  the control applies to this block. Use it for
 *                                  controls that belong to one block variation.
 * @param settings.order            Position among the registered controls. A
 *                                  negative number puts the control before the
 *                                  block's own. Default 0.
 *
 * @example
 * ```js
 * registerInspectorControl( 'my-plugin/sponsored', {
 * 	blockTypes: [ 'core/button' ],
 * 	panel: 'advanced',
 * 	label: __( 'Sponsored' ),
 * 	attributes: { isSponsored: { type: 'boolean', default: false } },
 * 	edit: ( { attributes, setAttributes } ) => (
 * 		<ToggleControl
 * 			label={ __( 'Sponsored link' ) }
 * 			checked={ attributes.isSponsored }
 * 			onChange={ ( isSponsored ) => setAttributes( { isSponsored } ) }
 * 		/>
 * 	),
 * } );
 * ```
 */
export function registerInspectorControl(
	name: string,
	settings: InspectorControlSettings
) {
	unregisterInspectorControl( name );

	const attributes = settings.attributes ?? {};
	const control = {
		hasValue: ( current: Record< string, any > ) =>
			Object.entries( attributes ).some(
				( [ key, schema ] ) =>
					current[ key ] !== undefined &&
					current[ key ] !== schema.default
			),
		reset: () =>
			Object.fromEntries(
				Object.entries( attributes ).map( ( [ key, schema ] ) => [
					key,
					schema.default,
				] )
			),
		...settings,
		name,
		order: settings.order ?? 0,
	};
	controlsByName.set( name, control );

	if ( settings.attributes ) {
		addFilter(
			'blocks.registerBlockType',
			name,
			( blockType, blockName: string ) =>
				control.blockTypes.includes( blockName )
					? {
							...blockType,
							attributes: {
								...blockType.attributes,
								...attributes,
							},
						}
					: blockType
		);
	}

	for ( const blockType of control.blockTypes ) {
		const key = getPanelKey( blockType, control.panel );
		controlsByPanel.set(
			key,
			[ ...( controlsByPanel.get( key ) ?? [] ), control ].sort(
				( a, b ) => a.order - b.order
			)
		);
	}
}

/**
 * Removes a control that was added with `registerInspectorControl`.
 *
 * @param name Name of the control.
 *
 * @example
 * ```js
 * unregisterInspectorControl( 'my-plugin/featured-image' );
 * ```
 */
export function unregisterInspectorControl( name: string ) {
	const control = controlsByName.get( name );
	if ( ! control ) {
		return;
	}

	controlsByName.delete( name );
	removeFilter( 'blocks.registerBlockType', name );

	for ( const blockType of control.blockTypes ) {
		const key = getPanelKey( blockType, control.panel );
		controlsByPanel.set(
			key,
			controlsByPanel.get( key )!.filter( ( item ) => item !== control )
		);
	}
}
