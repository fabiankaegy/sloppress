import {
	__experimentalToggleGroupControl as ToggleGroupControl,
	__experimentalToggleGroupControlOption as ToggleGroupControlOption,
} from '@wordpress/components';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import { unlock } from '../../lock-unlock';
import type { OverlayVisibilityControlProps } from '../types';

const { SizeControl } = unlock( blockEditorPrivateApis );

/**
 * Overlay Visibility Control component.
 *
 * @param props               Component props.
 * @param props.overlayMenu   Overlay menu setting ('never', 'mobile', 'always').
 * @param props.menuButtonAt  The size at which the menu gets its button.
 * @param props.setAttributes Function to update block attributes.
 * @return The overlay visibility control.
 */
export default function OverlayVisibilityControl( {
	overlayMenu,
	menuButtonAt,
	setAttributes,
}: OverlayVisibilityControlProps ) {
	return (
		<>
			<ToggleGroupControl
				label={ __( 'Overlay Visibility' ) }
				aria-label={ __( 'Configure overlay visibility' ) }
				value={ overlayMenu }
				help={ __(
					'Collapses the navigation options in a menu icon opening an overlay.'
				) }
				onChange={ ( value ) =>
					setAttributes( { overlayMenu: value as string } )
				}
				isBlock
			>
				<ToggleGroupControlOption value="never" label={ __( 'Off' ) } />
				<ToggleGroupControlOption
					value="mobile"
					label={ __( 'Mobile' ) }
				/>
				<ToggleGroupControlOption
					value="always"
					label={ __( 'Always' ) }
				/>
			</ToggleGroupControl>
			{ overlayMenu === 'mobile' && (
				<SizeControl
					label={ __( 'Menu button at' ) }
					value={ menuButtonAt }
					hasSpaces={ false }
					onChange={ ( value: string | undefined ) =>
						setAttributes( { menuButtonAt: value } )
					}
				/>
			) }
		</>
	);
}
