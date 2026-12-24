import { observableMap } from '@wordpress/compose';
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
 * @param settings.hasValue         Receives the attributes, and returns whether
 *                                  the control has a value.
 * @param settings.reset            Receives the attributes, and returns the
 *                                  ones to update to clear the value.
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
 * registerInspectorControl( 'my-plugin/featured-image', {
 * 	blockTypes: [ 'core/query' ],
 * 	panel: 'filters',
 * 	label: __( 'Featured image' ),
 * 	hasValue: ( { query } ) => !! query.hasFeaturedImage,
 * 	reset: ( { query } ) => ( {
 * 		query: { ...query, hasFeaturedImage: undefined },
 * 	} ),
 * 	edit: ( { attributes: { query }, setAttributes } ) => (
 * 		<ToggleControl
 * 			label={ __( 'Only posts with a featured image' ) }
 * 			checked={ !! query.hasFeaturedImage }
 * 			onChange={ ( hasFeaturedImage ) =>
 * 				setAttributes( { query: { ...query, hasFeaturedImage } } )
 * 			}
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

	const control = { ...settings, name, order: settings.order ?? 0 };
	controlsByName.set( name, control );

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

	for ( const blockType of control.blockTypes ) {
		const key = getPanelKey( blockType, control.panel );
		controlsByPanel.set(
			key,
			controlsByPanel.get( key )!.filter( ( item ) => item !== control )
		);
	}
}
