const PREFIX = '#setting=';

/** How long to wait for a screen, and for a setting that is not in it yet. */
const MAX_WAIT = 10000;

/** How long a setting is marked. */
const MARK_TIME = 2500;

const CLASS_NAME = 'commands-marked-setting';

let stopWaiting = () => {};

/**
 * Finds a setting on the screen.
 *
 * @param name The name of its control, or an ID or a class of the control or what is around it.
 */
function findSetting( name: string ): HTMLElement | null {
	const value = CSS.escape( name );
	const selectors = [
		`[name="${ value }"]:not([type="hidden"])`,
		`#${ value }`,
		// Such as a list of checkboxes.
		`[name="${ value }[]"]`,
		`.${ value }`,
	];
	for ( const selector of selectors ) {
		const elements = Array.from(
			document.querySelectorAll< HTMLElement >( `#wpbody ${ selector }` )
		);
		const element =
			elements.find(
				( item ) => item instanceof HTMLInputElement && item.checked
			) ?? elements[ 0 ];
		if ( element ) {
			return element;
		}
	}
	return null;
}

/**
 * Returns the part of the form that belongs to a setting: its label, its control and its description.
 *
 * @param element The control, or what is around it.
 */
const getRow = ( element: HTMLElement ) =>
	element.closest< HTMLElement >( 'tr' ) ??
	element.closest< HTMLElement >(
		'.admin-app__section, .form-field, fieldset, p'
	) ??
	element;

/**
 * Shows someone where a setting is, and puts the focus on it.
 *
 * @param element The control, or what is around it.
 */
function mark( element: HTMLElement ) {
	let target = element;
	let row = getRow( element );
	if ( ! row.offsetParent ) {
		// It only shows when another setting has a certain value, so that one is the place to go.
		const condition = row.closest< HTMLElement >( '[data-visible-when]' );
		const controls = condition
			? findSetting( JSON.parse( condition.dataset.visibleWhen! )[ 0 ] )
			: null;
		if ( ! controls ) {
			return;
		}
		target = controls;
		row = getRow( controls );
	}

	const control = target.matches( 'input, select, textarea, button' )
		? target
		: target.querySelector< HTMLElement >(
				'input:not([type="hidden"]), select, textarea, button'
			);
	row.scrollIntoView( { block: 'center' } );
	control?.focus( { preventScroll: true } );
	document
		.querySelectorAll( `.${ CLASS_NAME }` )
		.forEach( ( item ) => item.classList.remove( CLASS_NAME ) );
	row.classList.add( CLASS_NAME );
	setTimeout( () => row.classList.remove( CLASS_NAME ), MARK_TIME );
}

/**
 * Waits for the setting that an address names, and marks it.
 *
 * @param url The address.
 */
function waitForSetting( url: URL ) {
	stopWaiting();
	const name = decodeURIComponent( url.hash.slice( PREFIX.length ) );
	const check = () => {
		const { pathname, search, hash } = window.location;
		const element =
			pathname + search + hash === url.pathname + url.search + url.hash &&
			document.readyState !== 'loading' &&
			findSetting( name );
		if ( element ) {
			stopWaiting();
			mark( element );
		}
	};
	const interval = setInterval( check, 50 );
	const timeout = setTimeout( () => stopWaiting(), MAX_WAIT );
	stopWaiting = () => {
		clearInterval( interval );
		clearTimeout( timeout );
	};
	check();
}

/**
 * Makes addresses such as `options-general.php#setting=timezone_string` lead to the setting, on every
 * screen and also when the screen opens without a page load.
 */
export function markSettingsFromAddress() {
	if ( window.location.hash.startsWith( PREFIX ) ) {
		waitForSetting( new URL( window.location.href ) );
	}
	window.addEventListener(
		'click',
		( event ) => {
			const link =
				event.target instanceof Element &&
				event.target.closest< HTMLAnchorElement >( 'a[href]' );
			if (
				! link ||
				! link.hash.startsWith( PREFIX ) ||
				link.target === '_blank' ||
				event.metaKey ||
				event.ctrlKey ||
				event.shiftKey
			) {
				return;
			}
			const url = new URL( link.href );
			const { pathname, search } = window.location;
			if ( url.pathname + url.search === pathname + search ) {
				// It is on this screen, which can have changes that nobody saved yet.
				event.preventDefault();
				window.history.replaceState(
					window.history.state,
					'',
					url.href
				);
			}
			waitForSetting( url );
		},
		true
	);
}
