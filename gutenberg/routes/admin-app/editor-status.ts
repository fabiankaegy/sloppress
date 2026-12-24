import { __ } from '@wordpress/i18n';

/**
 * Says why the editor is not there yet, in the empty space of its toolbar.
 *
 * @param element The element of the editor.
 * @param text    The text. Without one, there is nothing to say anymore.
 * @param onRetry Loads the editor again.
 */
export function showStatus(
	element: HTMLElement,
	text?: string,
	onRetry?: () => void
) {
	let status = element.querySelector< HTMLElement >(
		'.admin-app-editor__status'
	);
	if ( ! text ) {
		status?.remove();
		return;
	}
	if ( ! status ) {
		status = document.createElement( 'div' );
		status.className = 'admin-app-editor__status';
		status.role = 'status';
		element.append( status );
	}
	status.replaceChildren( text );
	if ( onRetry ) {
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'button';
		button.textContent = __( 'Try again' );
		button.addEventListener( 'click', onRetry );
		status.append( button );
	}
}
