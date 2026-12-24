import { useEffect, useLayoutEffect, useRef } from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import {
	fetchAdmin,
	inOrder,
	RequestError,
	ServerHtml,
	showMessage,
	type Message,
} from '@wordpress/routes-admin-app';
import type { RefObject } from 'react';
import type { PostBoxes, Values } from './types';

const BOXES_CLASS = 'admin-post-form__boxes';

/** The form of the classic screen. Scripts look for it. */
const CLASSIC_FORM = {
	id: 'post',
	name: 'post',
	method: 'post',
	action: 'post.php',
	encType: 'multipart/form-data',
};

/** Where the classic screen has the title and the slug. */
const CLASSIC_TITLE = { id: 'title', type: 'hidden' };
const CLASSIC_SLUG = { id: 'post_name', name: 'post_name', type: 'hidden' };
const CLASSIC_SLUG_TEXTS = [ 'editable-post-name', 'editable-post-name-full' ];

/** The names of the buttons that change the status on the classic screen. */
const STATUS_BUTTONS = [ 'publish', 'saveasdraft', 'saveasprivate' ];

/**
 * The title and the slug for scripts of plugins. Yoast SEO reads both, and writes the slug that
 * someone enters in its preview to them. The slug is saved with the boxes then.
 *
 * @param props
 * @param props.title The title.
 * @param props.slug  The slug.
 */
function ClassicValues( { title, slug }: { title: string; slug: string } ) {
	const titleRef = useRef< HTMLInputElement >( null );
	useEffect( () => {
		titleRef.current?.dispatchEvent(
			new window.Event( 'input', { bubbles: true } )
		);
	}, [ title ] );
	return (
		<div hidden>
			<input ref={ titleRef } { ...CLASSIC_TITLE } value={ title } />
			<input { ...CLASSIC_SLUG } value={ slug } />
			{ CLASSIC_SLUG_TEXTS.map( ( id ) => (
				// A script can replace the text, so React adds a new one.
				<span key={ id + slug } id={ id }>
					{ slug }
				</span>
			) ) }
		</div>
	);
}

/** TinyMCE, which only is on the page when a box has an editor. */
interface TinyMce {
	/** Writes what is in the editors to their inputs. */
	triggerSave: () => void;
	editors?: { isDirty: () => boolean }[];
}

/** What scripts of plugins have on the page. */
interface PluginWindow {
	tinyMCE?: TinyMce;
	jQuery?: ( element: Element ) => unknown;
	/** Advanced Custom Fields. */
	acf?: {
		validation?: { reset?: ( form: unknown ) => void };
		addAction?: ( name: string, callback: () => void ) => void;
		removeAction?: ( name: string, callback: () => void ) => void;
	};
}

const pluginWindow = () => window as unknown as PluginWindow;

const getTinyMce = () => pluginWindow().tinyMCE;

/** What the page shows after it has loaded again. */
interface AfterReload {
	message: Message;
	scrollTop: number;
}

const AFTER_RELOAD_KEY = 'wp-admin-post-form-saved';

const getScroller = ( form: HTMLFormElement | null ) =>
	form?.closest( '#poststuff' );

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
 * Returns the URL that saves the boxes.
 *
 * Plugins that keep the values of their boxes in revisions tell the requests of both editors
 * apart. In the one of the block editor, they add the values to the last revision. That is only
 * right when it is from this save. Otherwise, they have to make one, as on the classic screen.
 *
 * @param url            The URL with the arguments of the block editor.
 * @param hasNewRevision Whether saving the fields made a revision.
 */
function getBoxesUrl( url: string, hasNewRevision: boolean ) {
	const { href, searchParams } = new URL( url, window.location.href );
	if ( hasNewRevision ) {
		return href;
	}
	searchParams.delete( 'meta-box-loader' );
	searchParams.delete( 'meta-box-loader-nonce' );
	return `${ href.split( '?' )[ 0 ] }?${ searchParams }`;
}

/**
 * Saves the boxes, with the request of the classic screen that the block editor sends too.
 *
 * @param url  The URL.
 * @param body What is in the boxes.
 * @return The URL that WordPress leads to then. Plugins add to it what they want to say.
 */
async function sendBoxes( url: string, body: FormData ) {
	const response = await fetchAdmin( url, { method: 'POST', body } );
	const html = await response.text();
	// See `_wp_answer_post_boxes_request()`. Plugins can print something before it.
	const answer = html.match( /{"savedUrl":"(?:[^"\\]|\\.)*"}/g )?.at( -1 );
	const savedUrl =
		answer &&
		new URL( JSON.parse( answer ).savedUrl, window.location.href );
	if ( ! savedUrl || ! savedUrl.protocol.startsWith( 'http' ) ) {
		throw new RequestError(
			[
				__( 'The fields are saved, but not the boxes below them.' ),
				getReason( html ),
			]
				.filter( Boolean )
				.join( ' ' )
		);
	}
	return savedUrl.href;
}

/**
 * Shows the meta boxes of plugins around the fields of a post, and saves them.
 *
 * Their markup belongs to the plugins. React only adds it. A save is the same for them as on
 * the classic screen: they can stop the `submit` event of the form, and the page loads again
 * after it, because only the server knows what the boxes have then.
 *
 * @param boxes              The boxes.
 * @param options
 * @param options.formRef    The form that they are in.
 * @param options.item       The post.
 * @param options.isReadOnly Whether someone else is editing the post.
 * @param options.isSaving   Whether the post is being saved.
 * @param options.onSubmit   Called with the button when someone saves, and no plugin has stopped it.
 * @param options.onInvalid  Called when a plugin has marked fields that are wrong.
 * @return The boxes for `RecordForm`, and the functions to save them. Null when there are none.
 */
export function usePostBoxes(
	boxes: PostBoxes | null | undefined,
	{
		formRef,
		item,
		isReadOnly,
		isSaving,
		onSubmit,
		onInvalid,
	}: {
		formRef: RefObject< HTMLFormElement | null >;
		item: Values;
		isReadOnly: boolean;
		isSaving: boolean;
		onSubmit: ( button?: HTMLElement | null ) => void;
		onInvalid: () => void;
	}
) {
	const isChangedRef = useRef( false );
	const isLeavingRef = useRef( false );
	const submit = useEvent( onSubmit );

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
		// The window gets the event last, after all plugins.
		const onSubmitEvent = ( event: SubmitEvent ) => {
			if ( event.target === form && ! event.defaultPrevented ) {
				event.preventDefault();
				submit( event.submitter );
			}
		};
		form.addEventListener( 'input', onChange );
		form.addEventListener( 'change', onChange );
		window.addEventListener( 'submit', onSubmitEvent );
		// A script that calls it has asked the plugins already.
		form.submit = () => submit();
		return () => {
			form.removeEventListener( 'input', onChange );
			form.removeEventListener( 'change', onChange );
			window.removeEventListener( 'submit', onSubmitEvent );
		};
	}, [ formRef, hasBoxes, submit ] );

	const invalid = useEvent( onInvalid );
	useEffect( () => {
		const { acf } = pluginWindow();
		if ( ! hasBoxes || ! acf?.addAction ) {
			return;
		}
		// It scrolls the page to its first message, but here, the form scrolls.
		const onFailure = () => {
			invalid();
			window.setTimeout( () =>
				formRef.current
					?.querySelector( '.acf-field.acf-error' )
					?.scrollIntoView( { block: 'center' } )
			);
		};
		acf.addAction( 'validation_failure', onFailure );
		return () => acf.removeAction?.( 'validation_failure', onFailure );
	}, [ formRef, hasBoxes, invalid ] );

	useLayoutEffect( () => {
		const saved = window.sessionStorage.getItem( AFTER_RELOAD_KEY );
		if ( ! hasBoxes || ! saved ) {
			return;
		}
		window.sessionStorage.removeItem( AFTER_RELOAD_KEY );
		const { message, scrollTop }: AfterReload = JSON.parse( saved );
		showMessage( message );
		getScroller( formRef.current )?.scrollTo( 0, scrollTop );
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
			// What someone types after the save has started would be lost.
			attributes: { ...CLASSIC_FORM, inert: isSaving },
			header: (
				<>
					{ getPart( 'hidden' ) }
					<ClassicValues
						title={ item.title }
						slug={ item.slug ?? '' }
					/>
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
		/** Whether the page loads again, so that nothing can get lost. */
		isLeaving: () => isLeavingRef.current,
		/** Tells plugins that the save is over, when the page does not load again. */
		release() {
			const { acf, jQuery } = pluginWindow();
			// It would not check the fields again.
			if ( formRef.current && jQuery ) {
				acf?.validation?.reset?.( jQuery( formRef.current ) );
			}
		},
		/**
		 * Reads what is in the boxes now, and what WordPress would reset without it.
		 *
		 * @return A function that saves it, and one to call when that does not happen.
		 */
		read() {
			getTinyMce()?.triggerSave();
			const body = new window.FormData( formRef.current! );
			// The fields have the status. WooCommerce adds the first one when it sends the form.
			STATUS_BUTTONS.forEach( ( name ) => body.delete( name ) );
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
				/**
				 * @param message        What to say when the page has loaded again.
				 * @param hasNewRevision Whether saving the fields made a revision.
				 */
				async save( message: Message, hasNewRevision: boolean ) {
					let url;
					try {
						url = await inOrder( () =>
							sendBoxes(
								getBoxesUrl( boxes.url, hasNewRevision ),
								body
							)
						);
					} catch ( error ) {
						keep();
						throw error;
					}
					const afterReload: AfterReload = {
						message,
						scrollTop:
							getScroller( formRef.current )?.scrollTop ?? 0,
					};
					window.sessionStorage.setItem(
						AFTER_RELOAD_KEY,
						JSON.stringify( afterReload )
					);
					isLeavingRef.current = true;
					window.location.assign( url );
				},
			};
		},
	};
}
