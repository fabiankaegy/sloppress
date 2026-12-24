/**
 * Copies text. The new API of browsers only works with HTTPS, so there is a way without it.
 *
 * @param text The text.
 * @param html The same with formatting.
 */
export async function copy( text: string, html?: string ) {
	if ( window.navigator.clipboard?.write && window.ClipboardItem ) {
		const items = [
			[ 'text/plain', text ],
			...( html ? [ [ 'text/html', html ] ] : [] ),
		].map( ( [ type, value ] ) => [
			type,
			new Blob( [ value ], { type } ),
		] );
		await window.navigator.clipboard.write( [
			new window.ClipboardItem( Object.fromEntries( items ) ),
		] );
		return;
	}
	const onCopy = ( event: ClipboardEvent ) => {
		event.preventDefault();
		event.clipboardData!.setData( 'text/plain', text );
		if ( html ) {
			event.clipboardData!.setData( 'text/html', html );
		}
	};
	document.addEventListener( 'copy', onCopy );
	const isCopied = document.execCommand( 'copy' );
	document.removeEventListener( 'copy', onCopy );
	if ( ! isCopied ) {
		throw new Error( 'The browser did not copy the text.' );
	}
}
