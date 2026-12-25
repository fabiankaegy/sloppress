import { hasBlockSupport } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { useMemo } from '@wordpress/element';
import { privateApis as globalStylesEnginePrivateApis } from '@wordpress/global-styles-engine';
import { useSettings } from '../components/use-settings';
import { store as blockEditorStore } from '../store';
import type { DesignedState } from '../store/designed-state';
import { useStyleOverride } from './utils';
import { unlock } from '../lock-unlock';
import type { BlockListBlockFeatureProps, BlockStyle } from './types';

/**
 * Styles of a block for the space that it has: the width of the block around it. So the same
 * card can be a row in the content and a stack in the sidebar.
 *
 * A theme names the sizes in `settings.viewport`, with `"container": true`. The styles are under
 * that name, as for a screen size: `style[ '@narrow' ]`.
 */
export interface SpaceSize {
	/** Name of the size, without the `@`. */
	name: string;
	/** Name for people. */
	label: string;
	/** Condition of the container query. */
	query: string;
	/** Smallest width in pixels. */
	min?: number;
	/** Largest width in pixels. */
	max?: number;
}

const { getContainerQuery, getContainerRules, getContainerSizes } = unlock(
	globalStylesEnginePrivateApis
) as {
	getContainerQuery: ( size: SpaceSize ) => string;
	getContainerRules: ( selector: string ) => string;
	getContainerSizes: ( settings: unknown ) => SpaceSize[];
};

export { getContainerQuery, getContainerRules, getContainerSizes };

/**
 * Whether people can design a block for its space. Only blocks with a layout: for a text or an
 * image alone, there would be a menu on every block and little to change.
 *
 * @param blockName Name of the block type.
 * @return Whether they can.
 */
export const supportsSpace = ( blockName: string ) =>
	hasBlockSupport( blockName, 'layout' ) || blockName === 'core/media-text';

const isShown = ( designed: DesignedState | null, clientId: string ) =>
	designed?.clientId === clientId && designed.name.startsWith( '@' );

/**
 * Makes the canvas show the styles for a size while someone designs it, also where the block
 * has another width.
 *
 * @param clientId The block.
 * @param css      Styles of the block, with container queries.
 * @return The styles, without the query of that size.
 */
export function useSpacePreview< Css extends string | undefined >(
	clientId: string,
	css: Css
): Css {
	const [ settings ] = useSettings( 'viewport' );
	const name = useSelect(
		( select ) => {
			const designed = unlock(
				select( blockEditorStore )
			).getDesignedState( clientId ) as DesignedState | null;
			return isShown( designed, clientId ) ? designed!.name : undefined;
		},
		[ clientId ]
	);
	return useMemo( () => {
		if ( ! name || ! css ) {
			return css;
		}
		// Only the styles of one size show.
		return getContainerSizes( settings ).reduce< string >(
			( result, size ) =>
				result.replaceAll(
					getContainerQuery( size ),
					`@${ size.name }` === name ? '@media all' : '@media not all'
				),
			css
		) as Css;
	}, [ css, name, settings ] );
}

/**
 * Lets the block around this one say how wide it is.
 *
 * Mirror of `_wp_render_block_space_support()`.
 *
 * @param props          Block props.
 * @param props.clientId The client ID of the block.
 * @param props.style    The style attribute of the block.
 */
function useBlockProps( {
	clientId,
	style,
}: BlockListBlockFeatureProps & { style?: BlockStyle } ) {
	const [ settings ] = useSettings( 'viewport' );
	const isNeeded = useMemo(
		() =>
			getContainerSizes( settings ).some(
				( { name } ) => style?.[ `@${ name }` ]
			),
		[ settings, style ]
	);
	useStyleOverride( {
		css: isNeeded
			? getContainerRules( `[data-block="${ clientId }"]` )
			: undefined,
	} );
	return undefined;
}

export default {
	useBlockProps,
	attributeKeys: [ 'style' ],
	hasSupport: () => true,
	isMatch: ( { style }: { style?: BlockStyle } ) =>
		!! style && Object.keys( style ).some( ( key ) => key[ 0 ] === '@' ),
};
