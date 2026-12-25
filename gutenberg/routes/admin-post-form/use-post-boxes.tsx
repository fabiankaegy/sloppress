import {
	flushSync,
	useCallback,
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { useEvent } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';
import {
	fetchAdmin,
	inOrder,
	RequestError,
	showMessage,
	waitForScripts,
	type Message,
} from '@wordpress/routes-admin-app';
import type { RefObject } from 'react';
import { ServerHtml } from '../admin-screen/server-html';
import { ClassicValues, getClassicTitle } from './classic-values';
import { BOXES_CLASS } from './content-control';
import { withPluginMessage } from './plugin-message';
import { followBoxes, getBoxValues, normalize } from './refresh-boxes';
import { followProblems, getNoticeText } from './show-problem';
import type { PostBoxes, SavedBoxes, SavedPost, Values } from './types';

/** The form of the classic screen. Scripts look for it. */
const CLASSIC_FORM = {
	id: 'post',
	name: 'post',
	method: 'post',
	action: 'post.php',
	encType: 'multipart/form-data',
};

/** The browser changes the line breaks of what it sends, so these are only sent when they are different. */
const LONG_TEXTS = [ 'content', 'excerpt' ];

/** The names of the buttons that change the status on the classic screen. */
const STATUS_BUTTONS = [ 'publish', 'saveasdraft', 'saveasprivate' ];

/** TinyMCE, which only is on the page when a box has an editor. */
interface TinyMce {
	/** Writes what is in the editors to their inputs. */
	triggerSave: () => void;
	get?: ( id: string ) => TinyMceEditor | null;
	editors?: TinyMceEditor[];
	on?: (
		event: 'AddEditor',
		callback: ( event: { editor: TinyMceEditor } ) => void
	) => void;
	off?: (
		event: 'AddEditor',
		callback: ( event: { editor: TinyMceEditor } ) => void
	) => void;
}

interface TinyMceEditor {
	isDirty: () => boolean;
	getContent: ( options: { format: 'raw' } ) => string;
	/** What it had when it opened, or when it was saved. */
	startContent: string;
	/** Whether the "Code" tab is open instead. */
	isHidden: () => boolean;
	save: () => void;
	on: ( events: string, callback: () => void ) => void;
	off: ( events: string, callback: () => void ) => void;
}

/** What says that someone works in an editor, whose frame keeps the events of the page to itself. */
const EDITOR_EVENTS = 'dirty change undo redo';

/**
 * Checks whether an element only moves or closes a box. Plugins can have controls in the heading.
 *
 * @param element The element.
 */
const isBoxHandle = ( element: Element ) =>
	!! element.closest(
		'.handlediv, .handle-order-higher, .handle-order-lower'
	) ||
	( !! element.closest( '.postbox-header' ) &&
		! element.closest( 'a, button, input, label, select, textarea' ) );

/** The buttons that save. */
const SAVE_BUTTONS = '#publish, #save-post';

/** Keys that only move the focus. */
const MOVING_KEYS = [ 'Tab', 'Shift', 'Escape' ];

/** What scripts of plugins have on the page. */
interface PluginWindow {
	tinyMCE?: TinyMce;
	jQuery?: ( target: Element | Document | Window | string ) => {
		off: ( events: string ) => void;
		trigger: ( event: string ) => void;
		removeClass: ( name: string ) => void;
	};
	/** The script of the classic screen for autosaves. */
	wp?: {
		autosave?: Record< 'local' | 'server', { resume?: () => void } >;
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

/**
 * Shows the notices of plugins after a save. Those that are not there anymore go away.
 *
 * @param html The markup of the notices.
 */
function showNotices( html: string ) {
	const element = document.getElementById( 'wp-admin-app-notices' );
	const { body } = new DOMParser().parseFromString( html, 'text/html' );
	const selector = '.notice, .error, .updated';
	const notices = Array.from( body.querySelectorAll( selector ) );
	const texts = new Set( notices.map( getNoticeText ) );
	const kept = new Set< string >();
	// `common.js` copies a notice when a plugin has a place for them too, so two can have the same text.
	element?.querySelectorAll( selector ).forEach( ( notice ) => {
		const text = getNoticeText( notice );
		if ( texts.has( text ) ) {
			kept.add( text );
		} else {
			notice.remove();
		}
	} );
	element?.append(
		...notices.filter( ( notice ) => ! kept.has( getNoticeText( notice ) ) )
	);
	// They get their button to close them.
	pluginWindow().jQuery?.( document ).trigger( 'wp-updates-notice-added' );
}

/** What the page shows after it has loaded again. */
interface AfterReload {
	/** The message, which is gone with the page. */
	message: Message;
	notices?: string;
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
	const response = await fetchAdmin( url, {
		method: 'POST',
		body,
		// Then an error is the plain page of WordPress, and not a screen of the app.
		headers: { 'X-WP-Admin-App': '1' },
	} );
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
 * the classic screen: they can stop the `submit` event of the form. After it, the boxes show
 * what the server has. When that needs a new page, it loads, see `refresh-boxes.ts`.
 *
 * @param boxes              The boxes.
 * @param options
 * @param options.formRef    The form that they are in.
 * @param options.item       The post.
 * @param options.isReadOnly Whether someone else is editing the post.
 * @param options.getSaved   Asks the server for the boxes after a save.
 * @param options.onSubmit   Called with the button when someone saves, and no plugin has stopped it.
 * @return The boxes for `RecordForm`, and the functions to save them. Null when there are none.
 */
export function usePostBoxes(
	boxes: PostBoxes | null | undefined,
	{
		formRef,
		item,
		isReadOnly,
		getSaved,
		onSubmit,
	}: {
		formRef: RefObject< HTMLFormElement | null >;
		item: Values;
		isReadOnly: boolean;
		getSaved: ( url: string ) => Promise< SavedBoxes >;
		onSubmit: ( button?: HTMLElement | null ) => void;
	}
) {
	const isChangedRef = useRef( false );
	const [ isUsed, setIsUsed ] = useState( false );
	const isUsedRef = useRef( false );
	const setUsed = useCallback( ( value: boolean ) => {
		isUsedRef.current = value;
		setIsUsed( value );
	}, [] );
	/** What was in the boxes when someone started to work, or after the last save. */
	const valuesRef = useRef< string >( undefined );
	const isOwnClickRef = useRef( false );
	const isLeavingRef = useRef( false );
	const isSavedRef = useRef( false );
	// Whether a plugin has stopped a save, to check something first. Many do that once for each page.
	const isCheckedRef = useRef( false );
	const boxesRef = useRef< ReturnType< typeof followBoxes > >( undefined );
	const buttonRef = useRef< HTMLElement | null >( null );
	// What someone types while the page loads again would be lost.
	const [ isClosed, setIsClosed ] = useState( false );
	const submit = useEvent( ( button: HTMLElement | null = null ) => {
		buttonRef.current = button;
		onSubmit( button );
	} );

	const hasBoxes = !! boxes;
	useEffect( () => {
		const form = formRef.current;
		if ( ! hasBoxes || ! form ) {
			return;
		}
		let isOpen = true;
		const onChange = ( event: Event ) => {
			// Scripts change inputs too, for example when they start.
			if (
				event.isTrusted &&
				( event.target as Element ).closest( `.${ BOXES_CLASS }` )
			) {
				isChangedRef.current = true;
				setUsed( true );
			}
		};
		// Nobody knows what a click in a box does. Its script can keep the change to itself.
		const onUse = ( event: Event ) => {
			const target = event.target as Element;
			if (
				event.isTrusted &&
				target.closest( `.${ BOXES_CLASS }` ) &&
				! isBoxHandle( target ) &&
				! (
					event instanceof KeyboardEvent &&
					MOVING_KEYS.includes( event.key )
				)
			) {
				setUsed( true );
			}
		};
		// Assistive technology can click without a pointer.
		const useEvents = [ 'pointerdown', 'click', 'keydown', 'drop' ];
		// What scripts write into the boxes when they start is not a change.
		let hasScripts = false;
		const compare = () => {
			const values = getBoxValues( form );
			valuesRef.current ??= values;
			if ( values !== valuesRef.current ) {
				setUsed( true );
			}
		};
		// Scripts can also write into a box from somewhere else on the page, and later than the click.
		const onPageUse = ( event: Event ) => {
			const button = ( event.target as Element ).closest?.(
				SAVE_BUTTONS
			);
			if (
				button &&
				event.type === 'click' &&
				! event.isTrusted &&
				! isOwnClickRef.current
			) {
				// A script of a plugin saves, and knows why.
				flushSync( () => setUsed( true ) );
			} else if ( ! hasScripts || isUsedRef.current ) {
			} else if ( button ) {
				flushSync( compare );
			} else if ( event.type !== 'pointerover' ) {
				valuesRef.current ??= getBoxValues( form );
				setTimeout( () => isOpen && compare() );
			}
		};
		const pageEvents = [
			'pointerdown',
			'pointerover',
			'focusin',
			'keydown',
			'click',
			'change',
		];
		const onEditorUse = () => setUsed( true );
		const onAddEditor = ( { editor }: { editor: TinyMceEditor } ) =>
			editor.on( EDITOR_EVENTS, onEditorUse );
		const problems = followProblems( form );
		const onBeforeSubmit = ( event: SubmitEvent ) => {
			if ( event.target === form ) {
				problems.start();
			}
		};
		// The window gets the event last, and the last listener of it is after all plugins.
		const onSubmitEvent = ( event: SubmitEvent ) => {
			if ( event.target !== form ) {
				return;
			}
			if ( event.defaultPrevented ) {
				isCheckedRef.current = true;
				problems.wait();
				return;
			}
			event.preventDefault();
			problems.end();
			submit( event.submitter );
		};
		boxesRef.current = followBoxes( form );
		form.addEventListener( 'input', onChange );
		form.addEventListener( 'change', onChange );
		// A script can stop the event in the box.
		useEvents.forEach( ( name ) =>
			form.addEventListener( name, onUse, true )
		);
		pageEvents.forEach( ( name ) =>
			window.addEventListener( name, onPageUse, true )
		);
		window.addEventListener( 'submit', onBeforeSubmit, true );
		window.addEventListener( 'submit', onSubmitEvent );
		void waitForScripts().then( () => {
			if ( isOpen ) {
				hasScripts = true;
				window.removeEventListener( 'submit', onSubmitEvent );
				window.addEventListener( 'submit', onSubmitEvent );
				getTinyMce()?.editors?.forEach( ( editor ) =>
					editor.on( EDITOR_EVENTS, onEditorUse )
				);
				getTinyMce()?.on?.( 'AddEditor', onAddEditor );
			}
		} );
		// A script that calls it has asked the plugins already.
		form.submit = () => {
			problems.end();
			submit();
		};
		return () => {
			isOpen = false;
			problems.end();
			boxesRef.current?.stop();
			form.removeEventListener( 'input', onChange );
			form.removeEventListener( 'change', onChange );
			useEvents.forEach( ( name ) =>
				form.removeEventListener( name, onUse, true )
			);
			getTinyMce()?.off?.( 'AddEditor', onAddEditor );
			getTinyMce()?.editors?.forEach( ( editor ) =>
				editor.off( EDITOR_EVENTS, onEditorUse )
			);
			pageEvents.forEach( ( name ) =>
				window.removeEventListener( name, onPageUse, true )
			);
			window.removeEventListener( 'submit', onBeforeSubmit, true );
			window.removeEventListener( 'submit', onSubmitEvent );
		};
	}, [ formRef, hasBoxes, setUsed, submit ] );

	useLayoutEffect( () => {
		const saved = window.sessionStorage.getItem( AFTER_RELOAD_KEY );
		if ( ! hasBoxes || ! saved ) {
			return;
		}
		window.sessionStorage.removeItem( AFTER_RELOAD_KEY );
		const { message, notices, scrollTop }: AfterReload =
			JSON.parse( saved );
		showMessage( message );
		if ( notices ) {
			showNotices( notices );
		}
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
		const body = new window.FormData(
			formRef.current!,
			// Its name and value say what a plugin does, such as publishing the post.
			boxes.hasOwnButtons ? buttonRef.current : null
		);
		if ( boxes.content ) {
			body.set( 'content', changes.content ?? item.content );
		}
		if ( ! boxes.hasOwnButtons ) {
			// The fields have the status. A script of a plugin can add the first one.
			STATUS_BUTTONS.forEach( ( name ) => body.delete( name ) );
		}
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
			attributes: { ...CLASSIC_FORM, inert: isClosed },
			header: (
				<>
					{ getPart( 'hidden' ) }
					{ item.title === undefined && (
						<ClassicValues data={ item } />
					) }
					{ getPart( 'top' ) }
				</>
			),
			children: getPart( 'main' ),
			aside: getPart( 'side' ),
		},
		/** Whether someone has worked in the boxes since the last save, so that there can be something to save. */
		isUsed,
		/** Whether someone changed something that is not saved. */
		hasChanges: () =>
			isChangedRef.current ||
			!! getTinyMce()?.editors?.some( ( editor ) => editor.isDirty() ),
		/** Whether the page loads again, so that nothing can get lost. */
		isLeaving: () => isLeavingRef.current,
		/** Whether the server has what was sent last. */
		isSaved: () => isSavedRef.current,
		/** Whether the button of a plugin asks for a preview. The script of the classic screen says so in an input. */
		isPreview: () =>
			boxes.hasOwnButtons &&
			new window.FormData( formRef.current! ).get( 'wp-preview' ) ===
				'dopreview',
		/**
		 * Clicks a button that saves, for the save shortcut. It does nothing when there is nothing to save.
		 *
		 * @param id The ID of the button.
		 */
		clickSave( id: string ) {
			isOwnClickRef.current = true;
			document.getElementById( id )?.click();
			isOwnClickRef.current = false;
		},
		/** Clicks the button of a plugin that saves, for the save shortcut. */
		clickOwnButton() {
			const buttons = Array.from(
				formRef.current!.elements as unknown as HTMLButtonElement[]
			).filter( ( { type } ) => type === 'submit' );
			(
				buttons.find( ( { name } ) =>
					[ 'save', 'publish' ].includes( name )
				) ?? buttons[ 0 ]
			)?.click();
		},
		/**
		 * Returns the texts of the post that are not in a field, when someone changed them. They are
		 * saved with the fields, so that a new post has them when it is published, and its revision.
		 */
		getTexts(): Values {
			const content = getChangedContent( formRef.current );
			const texts: Values = content === undefined ? {} : { content };
			// A plugin can write into it at any time.
			const title = getClassicTitle( formRef.current );
			if ( title !== undefined && title !== item.title ) {
				texts.title = title;
			}
			if (
				boxes.pluginFields.includes( 'excerpt' ) &&
				item.excerpt !== undefined
			) {
				getTinyMce()?.triggerSave();
				const excerpt = new window.FormData( formRef.current! ).get(
					'excerpt'
				);
				if (
					typeof excerpt === 'string' &&
					normalize( excerpt ) !== normalize( item.excerpt )
				) {
					texts.excerpt = excerpt;
				}
			}
			return texts;
		},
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
			body.delete( 'wp-preview' );
			for ( const id of LONG_TEXTS ) {
				if (
					// A plugin can have a text that the post type does not support.
					id in item &&
					! ( id in changes ) &&
					! boxes.pluginFields.includes( id )
				) {
					body.delete( id );
				}
			}
			const editor = getTinyMce()?.get?.( 'content' );
			const content = editor?.getContent( { format: 'raw' } );
			const sent = boxesRef.current!.send();
			const form = formRef.current!;
			const { activeElement } = form.ownerDocument;
			const focused = form.contains( activeElement )
				? ( activeElement as HTMLElement )
				: null;
			const needsPage = isCheckedRef.current;
			const mayNeedPage = needsPage || sent.mayNeedPage;
			setIsClosed( mayNeedPage );
			const openForm = () => {
				if ( boxes.hasOwnButtons ) {
					// The script of the classic screen turns them off when the form is sent, and waits for a new page.
					const { jQuery } = pluginWindow();
					jQuery?.( document ).trigger( 'autosave-enable-buttons' );
					jQuery?.( '#submitpost .spinner' ).removeClass(
						'is-active'
					);
				}
				if ( mayNeedPage ) {
					// Nothing can have the focus while the form is closed.
					flushSync( () => setIsClosed( false ) );
					focused?.focus( { preventScroll: true } );
				}
			};
			isChangedRef.current = false;
			isSavedRef.current = false;
			setUsed( false );
			const keep = () => {
				isChangedRef.current = true;
				setUsed( true );
				openForm();
			};
			const leave = (
				url: string,
				afterReload: Omit< AfterReload, 'scrollTop' >
			) => {
				window.sessionStorage.setItem(
					AFTER_RELOAD_KEY,
					JSON.stringify( {
						...afterReload,
						scrollTop:
							getScroller( formRef.current )?.scrollTop ?? 0,
					} )
				);
				isLeavingRef.current = true;
				window.location.assign( url );
			};
			return {
				keep,
				/**
				 * @param message        What to say when it is saved.
				 * @param hasNewRevision Whether saving the fields made a revision.
				 * @param onDone         Called when it is saved.
				 * @return What the server has for the post, or undefined when the page loads again.
				 */
				async save(
					message: Message,
					hasNewRevision: boolean,
					onDone?: () => void
				): Promise< SavedPost | undefined > {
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
					isSavedRef.current = true;
					onDone?.();
					const { jQuery, wp } = pluginWindow();
					// The script of the classic screen compares the content with the one from before the save.
					jQuery?.( window ).off( 'beforeunload.edit-post' );
					if ( needsPage ) {
						leave( url, { message } );
						return undefined;
					}
					if ( ! boxes.hasOwnButtons ) {
						showMessage( message );
					}

					let answer: SavedBoxes | undefined;
					try {
						answer = await getSaved( url );
					} catch {
						// The new page says what is wrong.
					}
					const lastMessage = withPluginMessage(
						message,
						answer?.message
					);
					if ( answer?.message || boxes.hasOwnButtons ) {
						showMessage( lastMessage );
					}
					const isShown =
						!! answer?.boxes && sent.refresh( answer.boxes );
					if ( ! isShown && ! isChangedRef.current ) {
						leave( url, {
							message: lastMessage,
							notices: answer?.notices,
						} );
						return undefined;
					}
					// Without the page, the boxes are as they were. The next save asks again.
					showNotices( answer?.notices ?? '' );
					if ( editor && content !== undefined ) {
						editor.startContent = content;
					}
					// What someone changed during the save has told the form already.
					valuesRef.current = undefined;
					// They stop when the form is sent.
					wp?.autosave?.local.resume?.();
					wp?.autosave?.server.resume?.();
					openForm();
					return answer?.saved;
				},
			};
		},
	};
}
