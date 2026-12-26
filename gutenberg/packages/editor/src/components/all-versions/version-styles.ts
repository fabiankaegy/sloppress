import type { Block } from '@wordpress/blocks';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import type { ViewportSettings } from '../../utils/types';
import { unlock } from '../../lock-unlock';

const { getViewportSizes } = unlock( globalStylesEnginePrivateApis ) as {
	getViewportSizes: (
		settings?: ViewportSettings
	) => { name: string; query: string }[];
};

type Visibility =
	boolean | { viewport?: Record< string, boolean | undefined > } | undefined;

/**
 * Hides the blocks that do not show at a size, as the site does. The canvas leaves them out for
 * its own size only.
 *
 * @param blocks   The blocks of the component.
 * @param viewport The setting `viewport` of the theme.
 * @return The styles.
 */
export function getHiddenBlocks(
	blocks: Block[],
	viewport?: ViewportSettings
) {
	const hidden = new Map< string, string[] >();
	const collect = ( block: Block ) => {
		const visibility = (
			block.attributes.metadata as
				{ blockVisibility?: Visibility } | undefined
		 )?.blockVisibility;
		const names =
			visibility === false
				? [ '' ]
				: Object.entries(
						( typeof visibility === 'object' &&
							visibility?.viewport ) ||
							{}
					)
						.filter( ( [ , isShown ] ) => isShown === false )
						.map( ( [ name ] ) => name );
		for ( const name of names ) {
			hidden.set( name, [
				...( hidden.get( name ) ?? [] ),
				`[data-block="${ block.clientId }"]:not(.is-selected, .has-child-selected)`,
			] );
		}
		block.innerBlocks.forEach( collect );
	};
	blocks.forEach( collect );
	const queries = Object.fromEntries(
		getViewportSizes( viewport ).map( ( { name, query } ) => [
			name,
			query,
		] )
	);
	return [ ...hidden ]
		.filter( ( [ name ] ) => ! name || queries[ name ] )
		.map( ( [ name, selectors ] ) => {
			const rule = `${ selectors.join() }{display:none!important}`;
			return name ? `@media ${ queries[ name ] }{${ rule }}` : rule;
		} )
		.join( '' );
}

/**
 * Returns the styles that the canvas and its copies have in this view. Elsewhere, the editor breaks
 * long words in each block, so nobody sees there that they run out of their box on the site.
 *
 * @param componentWidth The width that the component has on a page, if it is not all of it.
 */
export const getVersionStyles = ( componentWidth?: number ) =>
	`html,body{display:block!important;min-height:0!important;height:auto!important;overflow:hidden!important}
body{margin:0!important;padding:0!important}
html{background:none!important}
.is-root-container{display:flow-root!important;min-height:0!important${
		componentWidth
			? `;max-width:${ componentWidth }px;margin-inline:0 auto!important`
			: ''
	}}
[data-style-state]{outline:none!important}
.block-editor-block-list__block{overflow-wrap:inherit!important}
`;

/**
 * Returns the styles of a version that leaves out some blocks.
 *
 * @param clientIds The blocks.
 */
export const getStylesWithout = ( clientIds: string[] = [] ) =>
	clientIds.length
		? `${ clientIds
				.map( ( clientId ) => `[data-block="${ clientId }"]` )
				.join() }{display:none!important}`
		: '';
