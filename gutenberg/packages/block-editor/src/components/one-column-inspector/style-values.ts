import { __ } from '@wordpress/i18n';
import { getValueFromObjectPath } from '../../utils/object';

type Tree = Record< string, any >;

/**
 * Where the value of a control is in the styles, by the panel and the label of
 * the control. The labels are the ones of the panels in `global-styles/`.
 */
const getPaths = (): Record< string, Record< string, string[] > > => ( {
	typography: {
		[ __( 'Color' ) ]: [ 'color', 'text' ],
		[ __( 'Font' ) ]: [ 'typography', 'fontFamily' ],
		[ __( 'Size' ) ]: [ 'typography', 'fontSize' ],
		[ __( 'Appearance' ) ]: [ 'typography', 'fontWeight' ],
		[ __( 'Font style' ) ]: [ 'typography', 'fontStyle' ],
		[ __( 'Font weight' ) ]: [ 'typography', 'fontWeight' ],
		[ __( 'Line height' ) ]: [ 'typography', 'lineHeight' ],
		[ __( 'Letter spacing' ) ]: [ 'typography', 'letterSpacing' ],
		[ __( 'Line indent' ) ]: [ 'typography', 'textIndent' ],
		[ __( 'Columns' ) ]: [ 'typography', 'textColumns' ],
		[ __( 'Decoration' ) ]: [ 'typography', 'textDecoration' ],
		[ __( 'Orientation' ) ]: [ 'typography', 'writingMode' ],
		[ __( 'Letter case' ) ]: [ 'typography', 'textTransform' ],
		[ __( 'Text shadow' ) ]: [ 'typography', 'textShadow' ],
		[ __( 'Text alignment' ) ]: [ 'typography', 'textAlign' ],
	},
	background: {
		[ __( 'Color' ) ]: [ 'color', 'background' ],
		[ __( 'Gradient' ) ]: [ 'color', 'gradient' ],
		[ __( 'Image' ) ]: [ 'background', 'backgroundImage' ],
		[ __( 'Clip' ) ]: [ 'background', 'backgroundClip' ],
	},
	dimensions: {
		[ __( 'Content width' ) ]: [ 'layout', 'contentSize' ],
		[ __( 'Wide width' ) ]: [ 'layout', 'wideSize' ],
		[ __( 'Padding' ) ]: [ 'spacing', 'padding' ],
		[ __( 'Margin' ) ]: [ 'spacing', 'margin' ],
		[ __( 'Block spacing' ) ]: [ 'spacing', 'blockGap' ],
		[ __( 'Minimum height' ) ]: [ 'dimensions', 'minHeight' ],
		[ __( 'Minimum width' ) ]: [ 'dimensions', 'minWidth' ],
		[ __( 'Height' ) ]: [ 'dimensions', 'height' ],
		[ __( 'Width' ) ]: [ 'dimensions', 'width' ],
		[ __( 'Aspect ratio' ) ]: [ 'dimensions', 'aspectRatio' ],
	},
	border: {
		[ __( 'Border' ) ]: [ 'border', 'width' ],
		[ __( 'Radius' ) ]: [ 'border', 'radius' ],
		[ __( 'Shadow' ) ]: [ 'shadow' ],
	},
	transform: {
		[ __( 'Rotation' ) ]: [ 'transform', 'rotate' ],
		[ __( 'Offset' ) ]: [ 'transform', 'translate' ],
		[ __( 'Scale' ) ]: [ 'transform', 'scale' ],
	},
	elements: {
		[ __( 'Link' ) ]: [ 'elements', 'link', 'color', 'text' ],
		[ __( 'Heading' ) ]: [ 'elements', 'heading', 'color', 'text' ],
		[ __( 'Button' ) ]: [ 'elements', 'button', 'color', 'background' ],
		[ __( 'Captions' ) ]: [ 'elements', 'caption', 'color', 'text' ],
	},
} );

/**
 * Returns the path of a control in the styles, if it is a control for a style.
 *
 * @param sectionId The name of the panel.
 * @param label     The label of the control.
 */
export function getStylePath( sectionId: string, label: string ) {
	return getPaths()[ sectionId ]?.[ label ];
}

/**
 * Returns the paths of all controls in a panel.
 *
 * @param sectionId The name of the panel.
 */
export function getSectionPaths( sectionId: string ) {
	return Object.values( getPaths()[ sectionId ] ?? {} );
}

const preset = ( type: string, slug: unknown ) =>
	slug ? `var:preset|${ type }|${ slug }` : undefined;

/**
 * Returns the styles of a block, also those that it has in an attribute of
 * their own because they come from a preset.
 *
 * @param attributes The attributes of the block.
 */
export function getLocalStyle( attributes: Tree ): Tree {
	const style = attributes.style ?? {};
	return {
		...style,
		color: {
			...style.color,
			text: preset( 'color', attributes.textColor ) ?? style.color?.text,
			background:
				preset( 'color', attributes.backgroundColor ) ??
				style.color?.background,
			gradient:
				preset( 'gradient', attributes.gradient ) ??
				style.color?.gradient,
		},
		typography: {
			...style.typography,
			fontSize:
				preset( 'font-size', attributes.fontSize ) ??
				style.typography?.fontSize,
			fontFamily:
				preset( 'font-family', attributes.fontFamily ) ??
				style.typography?.fontFamily,
		},
	};
}

export const getStyleValue = ( style: Tree | undefined, path: string[] ) =>
	getValueFromObjectPath( style ?? {}, path );

const PRESETS: Record< string, string[] > = {
	color: [ 'color', 'palette' ],
	gradient: [ 'color', 'gradients' ],
	'font-size': [ 'typography', 'fontSizes' ],
	'font-family': [ 'typography', 'fontFamilies' ],
	spacing: [ 'spacing', 'spacingSizes' ],
	shadow: [ 'shadow', 'presets' ],
	'border-radius': [ 'border', 'radiusSizes' ],
};

interface Preset {
	slug: string;
	name?: string;
	color?: string;
}

/**
 * Finds a preset.
 *
 * @param type     The type of the preset, such as `font-size`.
 * @param slug
 * @param features The settings of the theme.
 */
function getPreset( type: string, slug: string, features?: Tree ) {
	const found: Tree | undefined = PRESETS[ type ]
		? ( getValueFromObjectPath( features ?? {}, PRESETS[ type ] ) as Tree )
		: undefined;
	const presets: Preset[] = Array.isArray( found )
		? found
		: [ 'custom', 'theme', 'default' ].flatMap(
				( origin ) => found?.[ origin ] ?? []
			);
	return presets.find( ( item ) => item.slug === slug );
}

const parsePreset = ( value: string ) =>
	(
		value.match( /^var:preset\|([^|]+)\|([^|]+)$/ ) ??
		value.match( /^var\(--wp--preset--([a-z-]+?)--([^)]+)\)$/ ) ??
		[]
	).slice( 1 );

/**
 * Returns the color to show for a value.
 *
 * @param value
 * @param features The settings of the theme, with its colors.
 */
export function getSwatch( value: unknown, features?: Tree ) {
	if ( typeof value !== 'string' ) {
		return undefined;
	}
	const [ type, slug ] = parsePreset( value );
	return type ? getPreset( type, slug, features )?.color : value;
}

/**
 * Returns the value of a style in words, or nothing when it is too complex.
 *
 * @param value
 * @param features The settings of the theme, with the names of the presets.
 */
export function formatStyleValue(
	value: unknown,
	features?: Tree
): string | undefined {
	if ( typeof value === 'number' ) {
		return String( value );
	}
	if ( typeof value === 'string' ) {
		const [ type, slug ] = parsePreset( value );
		if ( type ) {
			return getPreset( type, slug, features )?.name ?? slug;
		}
		// Functions such as `clamp()` say nothing to people.
		return value.includes( '(' ) || value.length > 24 ? undefined : value;
	}
	if ( value && typeof value === 'object' && ! Array.isArray( value ) ) {
		// The sides of a box, or its corners.
		const sides = Object.values( value ).map( ( side ) =>
			formatStyleValue( side, features )
		);
		const different = Array.from( new Set( sides ) );
		// More than two are hard to read.
		return different.length < 3 && ! different.includes( undefined )
			? different.join( ' / ' )
			: undefined;
	}
	return undefined;
}
