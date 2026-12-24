'use client';

import { useState, useTransition } from 'react';
import { _n, sprintf } from '@wordpress/i18n';

export function LikesButton( { likes, action, ...props } ) {
	const [ isPending, startTransition ] = useTransition();
	const [ answer, setAnswer ] = useState( null );
	const like = async () => {
		const next = await action();
		startTransition( () => setAnswer( next ) );
	};
	return (
		<>
			<button { ...props } type="button" disabled={ isPending } onClick={ () => startTransition( like ) }>
				♥ { sprintf( _n( '%s like', '%s likes', likes ), likes.toLocaleString() ) }
			</button>
			{ answer }
		</>
	);
}
