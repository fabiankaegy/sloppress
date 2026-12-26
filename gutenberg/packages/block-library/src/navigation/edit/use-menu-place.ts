import {
	privateApis as blockEditorPrivateApis,
	useSettings,
	useStyleOverride,
} from '@wordpress/block-editor';
import { useCallback } from '@wordpress/element';
import { unlock } from '../../lock-unlock';

const { getMenuButtonQuery, setMenuPlace } = unlock( blockEditorPrivateApis );

/**
 * Returns the CSS for a menu that gets its button at another size than the fixed one.
 *
 * Mirror of `_wp_render_menu_button_size()`.
 *
 * @param clientId The Navigation block.
 * @param query    Condition of the media query.
 */
function getMenuButtonCSS( clientId: string, query: string ) {
	const menu = `[data-block="${ clientId }"][data-block]`;
	const button = `${ menu } .wp-block-navigation__responsive-container-open`;
	const container = `${ menu } .wp-block-navigation__responsive-container:not(.is-menu-open)`;
	return `${ button }{display:none}${ container }{display:block;width:100%;position:relative;z-index:auto;background-color:inherit}${ container } .wp-block-navigation__responsive-container-close{display:none}@media ${ query }{${ button }{display:flex}${ container }{display:none}}`;
}

/**
 * Shows the button of a menu at another size than the fixed one, and the blocks of the header
 * that move into the menu.
 *
 * @param clientId     The Navigation block.
 * @param menuButtonAt The size, if the block has one.
 * @param isEnabled    Whether the menu gets a button at a size.
 * @return A ref for the element in the open menu that has these blocks.
 */
export default function useMenuPlace(
	clientId: string,
	menuButtonAt: string | undefined,
	isEnabled: boolean
) {
	const [ viewport ] = useSettings( 'viewport' );
	useStyleOverride( {
		css:
			isEnabled && menuButtonAt
				? getMenuButtonCSS(
						clientId,
						getMenuButtonQuery( { menuButtonAt }, viewport )
					)
				: undefined,
	} );
	return useCallback(
		( element: HTMLDivElement | null ) => setMenuPlace( clientId, element ),
		[ clientId ]
	);
}
