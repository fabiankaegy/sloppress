'use client';

import { useState } from 'react';
import { __ } from '@wordpress/i18n';
import { summarize } from './actions';

/** Shows a text while it is written on the server. */
export function Summary( { post } ) {
	const [ text, setText ] = useState( null );
	const [ isWriting, setIsWriting ] = useState( false );
	const start = async () => {
		setIsWriting( true );
		setText( '' );
		try {
			for await ( const part of await summarize( post ) ) {
				setText( ( current ) => current + part );
			}
		} catch {
			setText( __( 'The summary is not available now.' ) );
		}
		setIsWriting( false );
	};
	return (
		<div className="summary">
			<button type="button" onClick={ start } disabled={ isWriting }>
				{ isWriting ? __( 'Summarizing…' ) : __( 'Summarize' ) }
			</button>
			{ text !== null && (
				<p aria-live="polite" aria-busy={ isWriting }>
					{ text }
				</p>
			) }
		</div>
	);
}
