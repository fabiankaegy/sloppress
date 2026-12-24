'use client';

import { useActionState, useId } from 'react';
import { __ } from '@wordpress/i18n';
import { reply } from './actions';

export function ReplyForm( { post } ) {
	const id = useId();
	const [ state, action, isPending ] = useActionState( reply.bind( null, post ), null );
	return (
		<form className="reply" action={ action }>
			<label htmlFor={ `${ id }-author` }>{ __( 'Name' ) }</label>
			<input id={ `${ id }-author` } name="author" defaultValue={ state?.author } />
			<label htmlFor={ `${ id }-text` }>{ __( 'Reply' ) }</label>
			<textarea id={ `${ id }-text` } name="text" rows="4" defaultValue={ state?.text } />
			<button type="submit" disabled={ isPending }>
				{ isPending ? __( 'Sending…' ) : __( 'Send reply' ) }
			</button>
			<p role="status" className={ state?.error ? 'error' : undefined }>
				{ state?.error ?? state?.message }
			</p>
		</form>
	);
}
