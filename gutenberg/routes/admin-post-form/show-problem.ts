/** The classes that WordPress has for notices. Scripts also use the last two for controls and labels. */
const NOTICES = 'div.notice, div.error, div.updated';

/** How scripts mark a field, with ARIA, with the class of WordPress, or with the one of jQuery Validation. */
const INVALID =
	'[aria-invalid="true"], .form-invalid, :is(input, select, textarea).error';

const CONTROLS = 'input:not([type="hidden"]), select, textarea, button';

/** Someone does something else, so nothing may move anymore. */
const USER_EVENTS = [ 'pointerdown', 'keydown', 'wheel' ];

const isVisible = ( element: Element ) => element.checkVisibility?.() ?? true;

/**
 * Returns the text of a notice, without the button that `common.js` adds to it.
 *
 * @param notice The notice.
 */
export function getNoticeText( notice: Element ) {
	const copy = notice.cloneNode( true ) as Element;
	copy.querySelector( '.notice-dismiss' )?.remove();
	return copy.textContent.trim();
}

/** Returns the notices that people can see, with their text, because a script can use one again. */
const getNotices = () =>
	new Map(
		[ ...document.querySelectorAll< HTMLElement >( NOTICES ) ]
			.filter( isVisible )
			.map( ( notice ) => [ notice, getNoticeText( notice ) ] )
	);

/**
 * Returns the first field that is marked as invalid. When its box is closed, the box opens.
 *
 * @param form The form.
 */
function getInvalidField( form: HTMLFormElement ) {
	for ( const marked of form.querySelectorAll( INVALID ) ) {
		const field = marked.matches( CONTROLS )
			? marked
			: ( marked.querySelector( CONTROLS ) ?? marked );
		if ( ! isVisible( field ) ) {
			field
				.closest( '.postbox.closed' )
				?.querySelector< HTMLElement >( '.handlediv' )
				?.click();
		}
		if ( isVisible( field ) ) {
			return field as HTMLElement;
		}
	}
	return undefined;
}

/**
 * Brings into view why a script has stopped a save.
 *
 * On the classic screen, scripts scroll the window to it, which does nothing here. This finds the
 * first new notice, or else the first field that is marked as invalid. Some scripts ask the server
 * before they show one, so this waits until there is one, or until someone does something else.
 *
 * @param form The form.
 * @return What to call before the scripts get the event, when one has stopped the save, and to end it.
 */
export function followProblems( form: HTMLFormElement ) {
	let known: ReturnType< typeof getNotices > | undefined;
	let focused: Element | null = null;
	let observer: MutationObserver | undefined;

	const stop = () => {
		observer?.disconnect();
		observer = undefined;
		for ( const type of USER_EVENTS ) {
			window.removeEventListener( type, stop, true );
		}
	};

	const show = () => {
		const notice = [ ...getNotices() ].find(
			( [ element, text ] ) => known?.get( element ) !== text
		)?.[ 0 ];
		const problem = notice ?? getInvalidField( form );
		if ( ! problem ) {
			return;
		}
		stop();
		// A script can have moved the focus to the field already.
		if ( form.ownerDocument.activeElement === focused || ! notice ) {
			if ( notice && ! notice.hasAttribute( 'tabindex' ) ) {
				notice.tabIndex = -1;
			}
			problem.focus( { preventScroll: true } );
		}
		problem.scrollIntoView?.( { block: 'center' } );
	};

	return {
		/** Remembers what is there before the save. What a stopped save has shown is still new for the next one. */
		start() {
			stop();
			known ??= getNotices();
			focused = form.ownerDocument.activeElement;
		},
		wait() {
			observer = new window.MutationObserver( show );
			observer.observe( document.body, {
				subtree: true,
				childList: true,
				attributeFilter: [ 'class', 'style', 'hidden', 'aria-invalid' ],
			} );
			for ( const type of USER_EVENTS ) {
				window.addEventListener( type, stop, true );
			}
			show();
		},
		/** The save goes on. */
		end() {
			stop();
			known = undefined;
		},
	};
}
