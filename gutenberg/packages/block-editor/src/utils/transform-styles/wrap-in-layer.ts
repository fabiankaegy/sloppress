/**
 * Puts CSS into a cascade layer. It has to be the same as `_wp_wrap_in_style_layer()` in PHP.
 *
 * @param css   The CSS.
 * @param layer The name of the layer. Without one, the CSS stays as it is.
 * @return The CSS.
 */
export default function wrapInLayer( css: string, layer?: string ): string {
	if ( ! layer || ! css.trim() ) {
		return css;
	}
	// The layer makes the margins of a layout strong enough. In a layer, `!important` would even beat the one of a theme.
	const rules =
		layer === 'utilities.wp'
			? css.replace(
					/(margin-(?:left|right):\s*(?:auto|0))\s*!important/g,
					'$1'
				)
			: css;
	return `@layer ${ layer } {\n${ rules }\n}`;
}
