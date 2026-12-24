/**
 * Internal dependencies
 */
import { addPagePlugin } from './page-plugin';

export const BLOCK_THEME = 'twentytwentyfive';

/**
 * Shows the site with a block theme, but only in the browser of one test. The other
 * tests share the site, and use its classic theme. The editor opens without its guides.
 *
 * @param {Object} page     The page.
 * @param {Object} muPlugin The fixture for plugins.
 * @return {Promise<string>} The path of the plugin.
 */
export const useBlockTheme = ( page, muPlugin ) =>
	addPagePlugin(
		page,
		muPlugin,
		'e2e-block-theme',
		`foreach ( array( 'stylesheet', 'template' ) as $hook ) {
			add_filter( $hook, fn() => '${ BLOCK_THEME }' );
		}
		add_action( 'enqueue_block_editor_assets', function () {
			wp_add_inline_script( 'wp-edit-post', <<<'JS'
				for ( const guide of [ 'welcomeGuide', 'welcomeGuideTemplate' ] ) {
					wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', guide, false );
				}
			JS );
		} );`
	);
