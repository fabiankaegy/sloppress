'use client';

import { useOptimistic } from 'react';
import { _n, sprintf } from '@wordpress/i18n';

export function LikeButton( { count, action } ) {
	const [ shown, add ] = useOptimistic( count, ( current ) => current + 1 );
	return (
		<form
			className="like"
			action={ async () => {
				add();
				await action();
			} }
		>
			<button type="submit">
				<span aria-hidden="true">♥</span> { sprintf( _n( '%d like', '%d likes', shown ), shown ) }
			</button>
		</form>
	);
}
