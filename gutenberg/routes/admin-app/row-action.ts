import { waitForScripts } from './page';

/**
 * Clicks the link or the button of a row action, as if it was in the page. That
 * also runs the scripts that listen to it.
 *
 * @param html The markup of the row action.
 */
export async function clickRowAction( html: string ) {
	await waitForScripts();
	const container = document.createElement( 'div' );
	container.className = 'row-actions';
	container.hidden = true;
	container.innerHTML = html;
	document.getElementById( 'wpbody-content' )?.append( container );
	container.querySelector< HTMLElement >( 'a, button' )?.click();
	container.remove();
}
