import { useEffect, useRef } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	fetchAdmin,
	inOrder,
	RequestError,
	ServerHtml,
} from '@wordpress/routes-admin-app';
import type { RefObject } from 'react';
import type { PostBoxes, Values } from './types';

const BOXES_CLASS = 'admin-post-form__boxes';

/** The form of the classic screen. Scripts look for it, and when one of them sends it, WordPress still saves it. */
const CLASSIC_FORM = {
	id: 'post',
	name: 'post',
	method: 'post',
	action: 'post.php',
	encType: 'multipart/form-data',
};

/** TinyMCE, which only is on the page when a box has an editor. */
interface TinyMce {
	/** Writes what is in the editors to their inputs. */
	triggerSave: () => void;
	editors?: { isDirty: () => boolean }[];
}

const getTinyMce = () => ( window as unknown as { tinyMCE?: TinyMce } ).tinyMCE;

/**
 * Returns the text of a page on which WordPress or a plugin says what is wrong.
 *
 * @param html The page.
 */
const getReason = ( html: string ) =>
	new DOMParser()
		.parseFromString( html, 'text/html' )
		.querySelector( '.wp-die-message' )
		?.textContent?.trim();

/**
 * Saves the boxes, with the request of the classic screen that the block editor sends too.
 *
 * @param url  The URL.
 * @param body What is in the boxes.
 */
async function sendBoxes( url: string, body: FormData ) {
	const response = await fetchAdmin( url, {
		method: 'POST',
		body,
		// WordPress leads to the screen of the post then, and nobody needs that one.
		redirect: 'manual',
	} );
	if ( response.type !== 'opaqueredirect' && ! response.ok ) {
		throw new RequestError(
			[
				__( 'The fields are saved, but not the boxes below them.' ),
				getReason( await response.text() ),
			]
				.filter( Boolean )
				.join( ' ' )
		);
	}
}

/**
 * Shows the meta boxes of plugins around the fields of a post, and saves them.
 *
 * Their markup belongs to the plugins. React only adds it.
 *
 * @param boxes      The boxes.
 * @param formRef    The form that they are in.
 * @param isReadOnly Whether someone else is editing the post.
 * @return The boxes for `RecordForm`, and the functions to save them. Null when there are none.
 */
export function usePostBoxes(
	boxes: PostBoxes | null | undefined,
	formRef: RefObject< HTMLFormElement | null >,
	isReadOnly: boolean
) {
	const isChangedRef = useRef( false );

	const hasBoxes = !! boxes;
	useEffect( () => {
		const form = formRef.current;
		if ( ! hasBoxes || ! form ) {
			return;
		}
		const onChange = ( event: Event ) => {
			// Scripts change inputs too, for example when they start.
			if (
				event.isTrusted &&
				( event.target as Element ).closest( `.${ BOXES_CLASS }` )
			) {
				isChangedRef.current = true;
			}
		};
		form.addEventListener( 'input', onChange );
		form.addEventListener( 'change', onChange );
		return () => {
			form.removeEventListener( 'input', onChange );
			form.removeEventListener( 'change', onChange );
		};
	}, [ formRef, hasBoxes ] );

	if ( ! boxes ) {
		return null;
	}

	const getPart = ( name: 'top' | 'main' | 'side' | 'hidden' ) =>
		boxes[ name ] && (
			<div className={ BOXES_CLASS } inert={ isReadOnly }>
				<ServerHtml name={ name } html={ boxes[ name ] } />
			</div>
		);

	return {
		/** The props of `RecordForm` that add the boxes. */
		formProps: {
			attributes: CLASSIC_FORM,
			header: (
				<>
					{ getPart( 'hidden' ) }
					{ getPart( 'top' ) }
				</>
			),
			children: getPart( 'main' ),
			aside: getPart( 'side' ),
		},
		/** Whether someone changed something that is not saved. */
		hasChanges: () =>
			isChangedRef.current ||
			!! getTinyMce()?.editors?.some( ( editor ) => editor.isDirty() ),
		/**
		 * Reads what is in the boxes now. What someone changes later belongs to the next save.
		 *
		 * @param item The post, for what WordPress would reset without it.
		 * @return A function that saves it, and one to call when that does not happen.
		 */
		read( item: Values ) {
			getTinyMce()?.triggerSave();
			const body = new window.FormData( formRef.current! );
			const others = {
				comment_status: item.comment_status,
				ping_status: item.ping_status,
				sticky: item.sticky,
				post_author: item.author,
			};
			for ( const [ name, value ] of Object.entries( others ) ) {
				if ( value ) {
					body.append( name, String( value ) );
				}
			}
			isChangedRef.current = false;
			const keep = () => {
				isChangedRef.current = true;
			};
			return {
				keep,
				save: () =>
					inOrder( () => sendBoxes( boxes.url, body ) ).catch(
						( error ) => {
							keep();
							throw error;
						}
					),
			};
		},
	};
}
