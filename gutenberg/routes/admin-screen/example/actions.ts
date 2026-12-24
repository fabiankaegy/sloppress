'use server';

import { refresh } from '@wordpress/react-server';
// The functions of PHP have the names that they have there.
/* eslint-disable camelcase, @eslint-community/eslint-comments/disable-enable-pair */
import { example_add_note, example_remove_note } from 'wordpress';

/*
 * Each PHP function checks the nonce and what the user can do. `refresh()` sends the new
 * version of the screen with the answer.
 */

export async function addNote( nonce: string, text: string ) {
	example_add_note( nonce, text );
	refresh();
}

export async function removeNote( nonce: string, id: string ) {
	example_remove_note( nonce, id );
	refresh();
}
