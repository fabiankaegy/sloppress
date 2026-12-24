'use client';

import { useTransition } from 'react';
import { _n, sprintf } from '@wordpress/i18n';

export function LikesButton( { likes, action, ...props } ) {
	const [ isPending, startTransition ] = useTransition();
	return (
		<button { ...props } type="button" disabled={ isPending } onClick={ () => startTransition( () => action() ) }>
			♥ { sprintf( _n( '%d like', '%d likes', likes ), likes ) }
		</button>
	);
}
