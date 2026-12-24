'use server';

import { refresh } from '@wordpress/react-server';

/** Gets the screen again, because the browser saved the styles with the REST API. */
export async function refreshStyles() {
	refresh();
}
