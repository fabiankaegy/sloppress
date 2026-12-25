import type { useRegistry } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';

/**
 * Copies the address of a post, and says so.
 *
 * @param link     The address.
 * @param registry The registry.
 */
export default async function copyLink(
	link: string,
	registry: ReturnType< typeof useRegistry >
) {
	await window.navigator.clipboard.writeText( link );
	void registry
		.dispatch( noticesStore )
		.createSuccessNotice( __( 'Copied link to clipboard.' ), {
			id: 'editor-save',
			type: 'snackbar',
		} );
}
