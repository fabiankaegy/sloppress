import { getBlockTypes } from '@wordpress/blocks';
import {
	generateGlobalStyles,
	type GlobalStylesConfig,
} from '@wordpress/global-styles-engine';

interface FontFace {
	fontFamily?: string;
	fontStyle?: string;
	fontWeight?: string;
	src?: string | string[];
}

/** The editor has no `.wp-site-blocks` on its canvas, so the CSS for it has this padding on the body. */
const ROOT_PADDING_CSS =
	':where(body){padding-block:0}.wp-site-blocks{padding-top:var(--wp--style--root--padding-top);padding-bottom:var(--wp--style--root--padding-bottom)}';

const FONTS_ID = 'wp-styles-screen-fonts';
const FILTERS_ID = 'wp-styles-screen-filters';

/**
 * Returns the CSS for the fonts from the font library. The site already has those of the theme.
 *
 * @param config The styles.
 * @return The CSS.
 */
function getFontsCss( config: GlobalStylesConfig ) {
	const { custom = [] } = ( config.settings?.typography?.fontFamilies ??
		{} ) as { custom?: { fontFace?: FontFace[] }[] };
	return custom
		.flatMap( ( { fontFace } ) => fontFace ?? [] )
		.map( ( { fontFamily, fontStyle, fontWeight, src } ) => {
			const urls = [ src ?? [] ]
				.flat()
				.map( ( url ) => `url(${ JSON.stringify( url ) })` );
			return urls.length
				? `@font-face{font-family:${ fontFamily };font-style:${ fontStyle ?? 'normal' };font-weight:${ fontWeight ?? '400' };font-display:fallback;src:${ urls.join() }}`
				: '';
		} )
		.join( '' );
}

function getOrCreate( doc: Document, tag: string, id: string ) {
	let element = doc.getElementById( id );
	if ( ! element ) {
		element = doc.createElement( tag );
		element.id = id;
		( tag === 'style' ? doc.head : doc.body ).append( element );
	}
	return element;
}

/**
 * Shows styles on a page of the site, in the place of the ones that PHP printed. PHP has them all
 * in one element when the page is a preview.
 *
 * @param doc    The document of the page.
 * @param config The styles, together with those of the theme.
 */
export function applyStyles( doc: Document, config: GlobalStylesConfig ) {
	const element = doc.getElementById( 'global-styles-inline-css' );
	if ( ! element ) {
		return;
	}
	// PHP prints the order of the layers when the theme supports them.
	const hasLayers = !! doc.getElementById( 'wp-style-layers' );
	const [ sheets ] = generateGlobalStyles( config, getBlockTypes(), {
		styleOptions: { variationStyles: true },
		hasStyleLayers: hasLayers,
	} ) as [ { css?: string; layer?: string; assets?: string[] }[], unknown ];

	element.textContent = [
		...sheets,
		{
			css: config.settings?.useRootPaddingAwareAlignments
				? ROOT_PADDING_CSS
				: '',
			layer: hasLayers ? 'blocks.wp' : undefined,
		},
	]
		.map( ( { css = '', layer } ) =>
			layer ? `@layer ${ layer } {\n${ css }\n}` : css
		)
		.join( '\n' );
	// PHP prints the ones of the variations of a block again for each block.
	doc.getElementById( 'block-style-variation-styles-inline-css' )?.remove();

	getOrCreate( doc, 'style', FONTS_ID ).textContent = getFontsCss( config );

	const filters = getOrCreate( doc, 'div', FILTERS_ID );
	filters.hidden = true;
	filters.innerHTML = sheets
		.flatMap( ( { assets } ) => assets ?? [] )
		.join( '' );
}
