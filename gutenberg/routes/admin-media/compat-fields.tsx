import { useEffect, useRef, useState } from '@wordpress/element';
import { useRun } from '../admin-screen/actions';
import { requestAjax } from './ajax';

interface Attachment {
	compat: { item: string };
	nonces: { update: string | false };
}

/**
 * The fields that plugins add with `attachment_fields_to_edit`, and the taxonomies of
 * files. They save after each change, as in the classic library.
 *
 * @param props
 * @param props.id The ID of the attachment.
 */
export function CompatFields( { id }: { id: string } ) {
	const ref = useRef< HTMLFormElement >( null );
	const [ nonce, setNonce ] = useState( '' );
	const { run } = useRun();

	useEffect( () => {
		let isCurrent = true;
		void requestAjax< Attachment >( { action: 'get-attachment', id } )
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

	// React only knows the changes of its own controls, and scripts change them with
	// jQuery.
	const save = () => {
		const data = new FormData( ref.current ?? undefined );
		data.set( 'action', 'save-attachment-compat' );
		data.set( 'id', id );
		data.set( 'nonce', nonce );
		void run( async () => {
			await requestAjax( data );
		} );
	};
	const saveRef = useRef( save );
	useEffect( () => {
		saveRef.current = save;
	} );
	useEffect( () => {
		const form = ( window as any ).jQuery( ref.current );
		form.on( 'change', () => saveRef.current() );
		return () => form.off( 'change' );
	}, [] );

	return (
		<form
			ref={ ref }
			hidden={ ! nonce }
			className="admin-media-compat"
			onSubmit={ ( event ) => event.preventDefault() }
		/>
	);
}
