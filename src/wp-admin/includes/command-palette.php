<?php
/**
 * The command palette on the screens of the admin app.
 *
 * It needs the data of the site and some libraries that nothing else on a screen needs. So its scripts are in a
 * template at the end of the page, and a small script runs them when the browser has nothing else to do, or when
 * someone gets close to the search or uses the shortcut.
 *
 * @package WordPress
 * @subpackage Administration
 * @since 7.3.0
 */

/**
 * Prints the script that runs the ones of the command palette after the page.
 *
 * It is in the head, so that a click or the shortcut works as soon as the toolbar shows. An error can replace a page
 * that is past its head, and has it below the toolbar.
 *
 * It has no text of its own and shows nothing. The palette asks `isWanted` when it is there, and opens.
 *
 * @since 7.3.0
 */
function wp_print_command_palette_loader() {
	if ( ! wp_script_is( 'wp-core-commands', 'enqueued' ) || has_action( 'admin_print_footer_scripts', 'wp_print_command_palette_scripts' ) ) {
		return;
	}
	add_action( 'admin_print_footer_scripts', 'wp_print_command_palette_scripts', 9 );
	$script = <<<'JS'
		( () => {
			const opener = '#wp-admin-bar-command-palette';
			const isApple = /Mac|iP(hone|ad)/.test( navigator.platform );
			const onUse = ( event ) => {
				const isUse = event.type === 'click'
					? event.target.closest( opener )
					: event.key?.toLowerCase() === 'k' && ( isApple ? event.metaKey : event.ctrlKey ) && ! event.shiftKey && ! event.altKey;
				if ( isUse && ! event.defaultPrevented ) {
					event.preventDefault();
					event.stopPropagation();
					palette.isWanted = true;
					palette.load();
				}
			};
			const onApproach = ( event ) => event.target.closest?.( opener ) && palette.load();
			const listen = ( method ) => {
				[ 'keydown', 'click' ].forEach( ( type ) => document[ method ]( type, onUse, true ) );
				[ 'pointerover', 'focusin' ].forEach( ( type ) => document[ method ]( type, onApproach ) );
			};

			const run = async () => {
				await window.wpAdminAppListeners.run( document.querySelector( 'template.wp-command-palette-scripts' ) );
				if ( ! window.wp?.coreCommands ) {
					// It did not load, so the shortcut belongs to the browser again.
					palette.stop();
				}
			};

			let loading;
			const palette = window.wpCommandPalette = {
				isWanted: false,
				load: () => loading ??= new Promise( ( resolve ) => {
					if ( document.readyState === 'loading' ) {
						document.addEventListener( 'DOMContentLoaded', resolve );
					} else {
						resolve();
					}
				} ).then( run ),
				stop: () => listen( 'removeEventListener' ),
			};
			listen( 'addEventListener' );
			// Safari has no idle callbacks.
			window.addEventListener( 'load', () => window.requestIdleCallback ? requestIdleCallback( palette.load ) : setTimeout( palette.load, 500 ) );
		} )();
	JS;
	wp_print_inline_script_tag( $script, array( 'id' => 'wp-command-palette-loader' ) );
}

/**
 * Keeps the scripts that only the command palette needs from running with the page.
 *
 * A script of a plugin that adds commands waits with it. What any other script on the page depends on is printed as
 * always. It has to run right before the scripts of the footer.
 *
 * @since 7.3.0
 */
function wp_print_command_palette_scripts() {
	$scripts = wp_scripts();
	$waiting = array( 'wp-commands', 'wp-core-commands' );
	if ( ! in_array( 'wp-core-commands', $scripts->queue, true ) || in_array( 'wp-core-commands', $scripts->done, true ) ) {
		return;
	}
	foreach ( $scripts->queue as $handle ) {
		if ( ! in_array( $handle, $scripts->done, true ) && _wp_script_adds_commands( $handle ) ) {
			$waiting[] = $handle;
		}
	}
	wp_dequeue_script( $waiting );

	add_action(
		'admin_print_footer_scripts',
		static function () use ( $scripts, $waiting ) {
			$done = $scripts->done;
			// Browsers do not run what is in a template.
			echo '<template class="wp-command-palette-scripts">';
			$scripts->do_items( $waiting );
			echo "</template>\n";
			// A script that is printed after this still gets what it needs.
			$scripts->done = $done;
		},
		11
	);
}

/**
 * Checks whether a script is one of a plugin that depends on the command palette, itself or through others of plugins.
 *
 * The editor depends on the palette too, but who uses the editor does something on the screen.
 *
 * @since 7.3.0
 * @access private
 *
 * @param string $handle The handle of the script.
 * @return bool Whether it does.
 */
function _wp_script_adds_commands( $handle ) {
	$script = wp_scripts()->registered[ $handle ] ?? null;
	if ( ! $script || preg_match( '#^/wp-(admin|includes)/#', (string) $script->src ) ) {
		return false;
	}
	return array_intersect( array( 'wp-commands', 'wp-core-commands' ), $script->deps )
		|| array_any( $script->deps, '_wp_script_adds_commands' );
}
