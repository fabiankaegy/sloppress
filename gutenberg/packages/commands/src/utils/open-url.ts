/**
 * Opens an address like a click on a link does, so that a screen that opens links without a page
 * load does it here too, and can ask before changes are lost.
 *
 * @param url      The address.
 * @param isNewTab Whether to open it in a new tab.
 */
export function openUrl( url: string, isNewTab = false ) {
	const link = document.createElement( 'a' );
	link.href = url;
	link.hidden = true;
	if ( isNewTab ) {
		link.target = '_blank';
		link.rel = 'noopener';
	}
	document.body.append( link );
	link.click();
	link.remove();
}
