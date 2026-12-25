import { useEffect, useRef, useState } from '@wordpress/element';
import {
	postAjaxJson,
	type AdminScreenState,
} from '@wordpress/routes-admin-app';

interface Answer {
	compat: { item: string };
	nonces: { update: string | false };
}

/**
 * The fields that plugins add with `attachment_fields_to_edit`, and the taxonomies of
 * files. They save after each change, as in the classic library.
 *
 * @param props
 * @param props.id     The ID of the attachment.
 * @param props.change Saves a change. See `useAdminScreen()`.
 */
export function PluginFields( {
	id,
	change,
}: {
	id: string;
	change: AdminScreenState[ 'change' ];
} ) {
	const ref = useRef< HTMLFormElement >( null );
	const [ nonce, setNonce ] = useState( '' );

	useEffect( () => {
		let isCurrent = true;
		void postAjaxJson< Answer >( { action: 'get-attachment', id } )
			.then( ( { compat, nonces } ) => {
				if (
					isCurrent &&
					ref.current &&
					nonces.update &&
					compat.item.includes( 'compat-attachment-fields' )
				) {
					// Also runs the scripts in it.
					( window as any ).jQuery( ref.current ).html( compat.item );
					setNonce( nonces.update );
				}
			} )
			.catch( () => {} );
		return () => {
			isCurrent = false;
		};
	}, [ id ] );

	// React only knows the changes of its own controls, and scripts change these with jQuery.
	useEffect( () => {
		if ( ! nonce ) {
			return undefined;
		}
		const element = ref.current!;
		const form = ( window as any ).jQuery( element );
		const save = () => {
			const data = new URLSearchParams(
				// It has no files.
				new FormData( element ) as unknown as Record< string, string >
			);
			data.set( 'action', 'save-attachment-compat' );
			data.set( 'id', id );
			data.set( 'nonce', nonce );
			change( async () => {
				// The answer is the file, and not a message.
				await postAjaxJson( data );
			} );
		};
		form.on( 'change', save );
		return () => form.off( 'change', save );
	}, [ id, nonce, change ] );

	return (
		<form
			ref={ ref }
			hidden={ ! nonce }
			className="admin-app__plugin-fields"
			onSubmit={ ( event ) => event.preventDefault() }
		/>
	);
}
