/**
 * Copies a text. The clipboard of the browser only works with HTTPS.
 *
 * @param text The text.
 */
export async function copyText( text: string ) {
	if ( window.navigator.clipboard ) {
		await window.navigator.clipboard.writeText( text );
		return;
	}
	const { activeElement } = document;
	const field = document.createElement( 'textarea' );
	field.value = text;
	field.style.position = 'fixed';
	field.style.opacity = '0';
	document.body.append( field );
	field.select();
	document.execCommand( 'copy' );
	field.remove();
	( activeElement as HTMLElement | null )?.focus();
}
