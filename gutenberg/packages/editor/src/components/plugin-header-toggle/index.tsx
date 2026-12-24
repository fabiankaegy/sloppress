import type { ComponentProps, ReactNode } from 'react';
import { Button as WCButton, createSlotFill } from '@wordpress/components';
import { useViewportMatch } from '@wordpress/compose';
import MoreMenuItem from '../more-menu/more-menu-item';

interface PluginHeaderToggleProps {
	disabled?: boolean;
	icon: ComponentProps< typeof WCButton >[ 'icon' ];
	isPressed: boolean;
	label: string;
	onChange: ( isPressed: boolean ) => void;
}

/**
 * How many toggles the header shows. The options menu lists all of them.
 */
const MAX_BUTTONS = 3;

const { Fill, Slot } = createSlotFill( 'PluginHeaderToggle' );
const { Fill: MenuFill, Slot: MenuSlot } = createSlotFill(
	'PluginHeaderToggle/menu'
);

/**
 * Renders a button in the header that turns something in the editor on or off,
 * for example an overlay on the canvas.
 *
 * The options menu lists it too. On screens narrower than 960 pixels, and
 * when plugins add more than three toggles, that is the only place that shows it.
 *
 * @param {Object}   props            Component properties.
 * @param {boolean}  [props.disabled] Whether the toggle is disabled.
 * @param {Object}   props.icon       The icon of the button.
 * @param {boolean}  props.isPressed  Whether the toggle is on.
 * @param {string}   props.label      What the toggle shows or does. Keep it the same in both states.
 * @param {Function} props.onChange   The function to call with the new state.
 *
 * @example
 * ```jsx
 * import { __ } from '@wordpress/i18n';
 * import { useState } from '@wordpress/element';
 * import { PluginHeaderToggle } from '@wordpress/editor';
 * import { seen } from '@wordpress/icons';
 *
 * const ReadabilityToggle = () => {
 * 	const [ isVisible, setIsVisible ] = useState( false );
 * 	return (
 * 		<PluginHeaderToggle
 * 			icon={ seen }
 * 			label={ __( 'Readability hints' ) }
 * 			isPressed={ isVisible }
 * 			onChange={ setIsVisible }
 * 		/>
 * 	);
 * };
 * ```
 *
 * @return The rendered component.
 */
function PluginHeaderToggle( {
	disabled,
	icon,
	isPressed,
	label,
	onChange,
}: PluginHeaderToggleProps ) {
	const toggle = () => onChange( ! isPressed );
	return (
		<>
			<Fill>
				<WCButton
					accessibleWhenDisabled
					disabled={ disabled }
					icon={ icon }
					isPressed={ isPressed }
					label={ label }
					onClick={ toggle }
					size="compact"
				/>
			</Fill>
			<MenuFill>
				<MoreMenuItem
					disabled={ disabled }
					isSelected={ isPressed }
					onClick={ toggle }
					role="menuitemcheckbox"
				>
					{ label }
				</MoreMenuItem>
			</MenuFill>
		</>
	);
}

function PluginHeaderToggleSlot() {
	const isLargeViewport = useViewportMatch( 'large' );
	if ( ! isLargeViewport ) {
		return null;
	}
	return (
		<Slot>
			{ ( toggles ) => {
				const buttons = ( toggles as ReactNode[] ).slice(
					0,
					MAX_BUTTONS
				);
				return (
					buttons.length > 0 && (
						<div className="editor-header__plugin-toggles">
							{ buttons }
						</div>
					)
				);
			} }
		</Slot>
	);
}

PluginHeaderToggle.Slot = PluginHeaderToggleSlot;
PluginHeaderToggle.MenuSlot = MenuSlot;

export default PluginHeaderToggle;
