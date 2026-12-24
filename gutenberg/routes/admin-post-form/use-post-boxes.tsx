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
import { BOXES_CLASS } from './content-control';
import type { PostBoxes, Values } from './types';

/** The form of the classic screen. Scripts look for it. */
const CLASSIC_FORM = {
	id: 'post',
	name: 'post',
	method: 'post',
	action: 'post.php',
	encType: 'multipart/form-data',
};

/** Where the classic screen has the title, the excerpt and the slug. */
const CLASSIC_TITLE = { id: 'title', name: 'post_title', type: 'hidden' };
const CLASSIC_EXCERPT = { id: 'excerpt', name: 'excerpt', type: 'hidden' };
const CLASSIC_SLUG = { id: 'post_name', name: 'post_name', type: 'hidden' };
const CLASSIC_SLUG_TEXTS = [ 'editable-post-name', 'editable-post-name-full' ];

/** The browser changes the line breaks of what it sends, so these are only sent when they are different. */
const LONG_TEXTS = [ 'content', 'excerpt' ];

/** The names of the buttons that change the status on the classic screen. */
const STATUS_BUTTONS = [ 'publish', 'saveasdraft', 'saveasprivate' ];

/**
 * What the form has, for the scripts of the classic screen, which make autosaves from it, and of
 * plugins. Yoast SEO also writes the slug that someone enters in its preview to its input. It is
 * saved with the boxes then.
 *
 * @param props
 * @param props.item         The post.
 * @param props.pluginFields The fields that are in the box of a plugin.
 */
function ClassicValues( {
	item: { title, excerpt, slug = '' },
	pluginFields,
}: {
	item: Values;
	pluginFields: string[];
} ) {
	const titleRef = useRef< HTMLInputElement >( null );
	useEffect( () => {
		titleRef.current?.dispatchEvent(
			new window.Event( 'input', { bubbles: true } )
		);
	}, [ title ] );
	return (
		<div hidden>
			{ title !== undefined && (
				<input ref={ titleRef } { ...CLASSIC_TITLE } value={ title } />
			) }
			{ excerpt !== undefined && ! pluginFields.includes( 'excerpt' ) && (
				<input { ...CLASSIC_EXCERPT } value={ excerpt } />
			) }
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
	get?: ( id: string ) => TinyMceEditor | null;
	editors?: TinyMceEditor[];
}

interface TinyMceEditor {
	isDirty: () => boolean;
	getContent: ( options: { format: 'raw' } ) => string;
	/** What it had when it opened. */
	startContent: string;
	/** Whether the "Code" tab is open instead. */
	isHidden: () => boolean;
	save: () => void;
}

/** What scripts of plugins have on the page. */
interface PluginWindow {
	tinyMCE?: TinyMce;
	jQuery?: ( target: Element | Window ) => {
		off: ( events: string ) => void;
	};
	/** Advanced Custom Fields. */
	acf?: {
		validation?: { reset?: ( form: unknown ) => void };
		addAction?: ( name: string, callback: () => void ) => void;
		removeAction?: ( name: string, callback: () => void ) => void;
	};
}

const pluginWindow = () => window as unknown as PluginWindow;

const getTinyMce = () => pluginWindow().tinyMCE;

/**
 * Removes what marks the cursor when someone changes the tab of the editor.
 *
 * @param html The content.
 */
const withoutBookmarks = ( html: string ) =>
	html.replace( /<span [^>]*data-mce-type="bookmark".*?<\/span>/gs, '' );

/**
 * Returns the content that is in the classic editor.
 *
 * @param form The form with the editor.
 * @return The content, or undefined when nobody changed it. The editor cleans up what it shows,
 *         which would change content that is made of blocks.
 */
function getChangedContent( form: HTMLFormElement | null ) {
	const textarea = form?.querySelector< HTMLTextAreaElement >( '#content' );
	const editor = getTinyMce()?.get?.( 'content' );
	if ( editor && ! editor.isHidden() ) {
		// Autosaves and plugins save the editor too, so it does not know whether it is changed.
		if (
			withoutBookmarks( editor.getContent( { format: 'raw' } ) ) ===
			withoutBookmarks( editor.startContent )
		) {
			return undefined;
		}
		editor.save();
	}
	return textarea?.value === textarea?.defaultValue
		? undefined
		: textarea?.value;
}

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
 * Sends the boxes, with the request of the classic screen that the block editor sends too.
 *
 * @param url     The URL.
 * @param body    What is in the boxes.
 * @param problem What to say when it does not work.
 * @return The URL that WordPress leads to then. Plugins add to it what they want to say.
 */
async function sendBoxes(
	url: string,
	body: FormData,
	problem: string = __(
		'The fields are saved, but not the boxes below them.'
	)
) {
	const response = await fetchAdmin( url, { method: 'POST', body } );
	const html = await response.text();
	// See `_wp_answer_post_boxes_request()`. Plugins can print something before it.
	const answer = html.match( /{"savedUrl":"(?:[^"\\]|\\.)*"}/g )?.at( -1 );
	const savedUrl =
		answer &&
		new URL( JSON.parse( answer ).savedUrl, window.location.href );
	if ( ! savedUrl || ! savedUrl.protocol.startsWith( 'http' ) ) {
		throw new RequestError(
			[ problem, getReason( html ) ].filter( Boolean ).join( ' ' )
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

	const getBody = ( changes: Values ) => {
		getTinyMce()?.triggerSave();
		const body = new window.FormData( formRef.current! );
		if ( boxes.content ) {
			body.set( 'content', changes.content ?? item.content );
		}
		// The fields have the status. WooCommerce adds the first one when it sends the form.
		STATUS_BUTTONS.forEach( ( name ) => body.delete( name ) );
		const others = {
			comment_status: item.comment_status,
			ping_status: item.ping_status,
			sticky: item.sticky,
			author: item.author,
		};
		for ( const [ id, value ] of Object.entries( others ) ) {
			// A check box that is off is not in the form, so the one of a plugin decides.
			if ( value && ! boxes.pluginFields.includes( id ) ) {
				body.append(
					id === 'author' ? 'post_author' : id,
					String( value )
				);
			}
		}
		return body;
	};

	return {
		/** The props of `RecordForm` that add the boxes. */
		formProps: {
			// What someone types after the save has started would be lost.
			attributes: { ...CLASSIC_FORM, inert: isSaving },
			header: (
				<>
					{ getPart( 'hidden' ) }
					<ClassicValues
						item={ item }
						pluginFields={ boxes.pluginFields }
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
		/** Returns the content that someone changed. */
		getContent: () => getChangedContent( formRef.current ),
		/**
		 * Returns the URL of the preview, after plugins could add what is in their boxes.
		 *
		 * @param changes What is not saved.
		 */
		preview( changes: Values ) {
			const body = getBody( changes );
			body.set( 'wp-preview', 'dopreview' );
			return sendBoxes(
				getBoxesUrl( boxes.url, false ),
				body,
				__( 'The preview does not work.' )
			);
		},
		/**
		 * Reads what is in the boxes now, and what WordPress would reset without it.
		 *
		 * @param changes What the fields save.
		 * @return A function that saves it, and one to call when that does not happen.
		 */
		read( changes: Values ) {
			const body = getBody( changes );
			for ( const id of LONG_TEXTS ) {
				if (
					! ( id in changes ) &&
					! boxes.pluginFields.includes( id )
				) {
					body.delete( id );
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
				 * @param onDone         Called before the page loads again.
				 */
				async save(
					message: Message,
					hasNewRevision: boolean,
					onDone?: () => void
				) {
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
					onDone?.();
					isLeavingRef.current = true;
					// The script of the classic screen compares the content with the one from before the save.
					pluginWindow()
						.jQuery?.( window )
						.off( 'beforeunload.edit-post' );
					window.location.assign( url );
				},
			};
		},
	};
}
