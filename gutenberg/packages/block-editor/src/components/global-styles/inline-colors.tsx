import { ColorPalette } from '@wordpress/components';
import { createContext, useContext } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Field } from '@wordpress/ui';
import type { ColorGradientOptions } from '../colors-gradients/types';
import type { ColorGradientTabConfig } from './types';

/**
 * Whether the color items of the style panels show the colors right away, and
 * not in a dropdown. Then there are no gradients and no custom colors. The value
 * is the label of the text color, which is the only one in an icon.
 */
export const InlineColorsContext = createContext< string | undefined >(
	undefined
);

type Palette = { name: string; colors: { color: string; name: string }[] };

/**
 * Shows the colors of the theme, or those of WordPress when it has none.
 *
 * @param props
 * @param props.colors         The palettes.
 * @param props.inheritedSlug  Slug of the color without one of its own.
 * @param props.inheritedValue The color without one of its own.
 * @param props.name           Which color it is.
 * @param props.setValue       Changes the color.
 * @param props.userSlug       Slug of the color of the block.
 * @param props.userValue      The color of the block.
 */
export function InlineColors( {
	colors,
	inheritedSlug,
	inheritedValue,
	name,
	setValue,
	userSlug,
	userValue,
}: Omit< ColorGradientTabConfig, 'key' > & {
	name: string;
	colors: ColorGradientOptions[ 'colors' ];
} ) {
	// The color items always pass a list of palettes.
	const palettes = ( colors ?? [] ) as Palette[];
	const ofWordPress = _x(
		'Default',
		'Indicates this palette comes from WordPress.'
	);
	const ownPalettes = palettes.filter(
		( palette ) => palette.name !== ofWordPress
	);
	const textLabel = useContext( InlineColorsContext );
	const label = name === 'background' ? __( 'Background' ) : textLabel;
	const hasOwn = userValue !== undefined;

	return (
		<Field.Root>
			<Field.VisualLabel>{ label }</Field.VisualLabel>
			<ColorPalette
				aria-label={ label }
				colors={ ( ownPalettes.length
					? ownPalettes
					: palettes
				).flatMap( ( palette ) => palette.colors ) }
				value={ hasOwn ? userValue : inheritedValue }
				selectedSlug={ hasOwn ? userSlug : inheritedSlug }
				onChange={ ( color, _index, slug ) =>
					! hasOwn && color === undefined
						? // The inherited color looks selected, so a click keeps it.
							setValue( inheritedValue, inheritedSlug )
						: setValue( color, slug )
				}
				clearable={ false }
				disableCustomColors
			/>
		</Field.Root>
	);
}
