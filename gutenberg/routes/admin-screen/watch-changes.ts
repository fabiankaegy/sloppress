import { __ } from '@wordpress/i18n';

type Control = HTMLInputElement | HTMLSelectElement | HTMLTextAreaElement;

const CONTROLS =
	':is(input:not([type="submit"], [type="button"], [type="reset"], [type="image"]), select, textarea)[name]';

/** What a script of WordPress saves right away, without the form, or in its own way. */
const SAVED_BY_SCRIPTS =
	'.application-passwords, body.profile-php #color-picker, .admin-app__quick-edit';

/**
 * Editors in a form do not say when their text changes. The one of a comment does: it has no
 * visual version, so it is a text field with buttons.
 */
const EDITORS =
	'iframe, .wp-editor-wrap:not(.html-active:not(:has(.wp-switch-editor)))';

const getControls = ( container: HTMLElement ) =>
	Array.from( container.querySelectorAll< Control >( CONTROLS ) ).filter(
		( control ) => control.form && ! control.closest( SAVED_BY_SCRIPTS )
	);

/**
 * Checks whether a control has the value from the server.
 *
 * @param control The control.
 */
function isDefault( control: Control ) {
	if ( control instanceof HTMLSelectElement ) {
		const options = Array.from( control.options );
		if ( control.multiple ) {
			return options.every(
				( { selected, defaultSelected } ) =>
					selected === defaultSelected
			);
		}
		const selected = options.filter(
			( { defaultSelected } ) => defaultSelected
		);
		const first =
			selected.at( -1 ) ?? options.find( ( { disabled } ) => ! disabled );
		return ! first || first.selected;
	}
	if ( [ 'checkbox', 'radio' ].includes( control.type ) ) {
		return (
			( control as HTMLInputElement ).checked ===
			( control as HTMLInputElement ).defaultChecked
		);
	}
	// The browser changes the line breaks in the value.
	return control.value === control.defaultValue.replace( /\r\n?/g, '\n' );
}

/**
 * Checks whether a hidden field has another value than on the server, which only those of a
 * component know. One that is off sends nothing.
 *
 * @param control The control.
 * @return Undefined when the control does not know it.
 */
function isKnownFieldChanged( control: Control ) {
	const saved = control.dataset.adminAppValue;
	return saved === undefined
		? undefined
		: ( control.disabled ? '' : control.value ) !== saved;
}

/**
 * Watches the forms of a screen, and shows on the button that saves whether there is
 * something to save.
 *
 * Scripts can change a field without an event. So this looks at the values after everything
 * that the user does, and at the hidden fields and the elements when they change.
 *
 * @param container     The element with the forms.
 * @param isSaved       Whether the server has just answered to one of them.
 * @param onChange      Runs when something is different from what the server has, or no longer is.
 * @param initialValues Optional snapshot of control values taken before a user edit occurred while
 *                      the deferred forms bundle was loading.
 * @return Stops it.
 */
export function watchChanges(
	container: HTMLElement,
	isSaved: boolean,
	onChange: ( isChanged: boolean ) => void,
	initialValues?: Map< Element, string >
) {
	const button = container.querySelector< HTMLInputElement >(
		'[data-admin-app-save]'
	);
	const status = container.querySelector( '.admin-app__form-status' );
	const canSeeChanges = ! button?.form?.querySelector( EDITORS );
	/** The controls, and the values of those that do not know what they had. */
	let controls = new Map< Control, string >();
	// `user-profile.js` fills in a password for a new user, a moment later. For other users, someone
	// has asked for a new one, which is a change. Only the field for a new user has `data-reveal`:
	// the other one can be open already when this starts.
	const passwords = getControls( container ).filter(
		( { dataset } ) => dataset.pw && dataset.reveal
	);
	const hasFirstPassword = ( control: Control ) =>
		passwords.includes( control ) && control.value === control.dataset.pw;
	let isChanged = false;
	/** Such as an editor for code, which writes its text into a field when it is sent. */
	let isOtherChanged = false;
	let canSaySaved =
		isSaved &&
		! document.querySelector(
			'#wp-admin-app-notices :is(.notice-error, .error):not(.hide-if-js, .wp-admin-notifications-problem)'
		);

	const remember = ( snapshot?: Map< Element, string > ) => {
		controls = new Map(
			getControls( container ).map( ( control ) => [
				control,
				snapshot?.get( control ) ?? control.value,
			] )
		);
	};

	const show = () => {
		if ( ! button ) {
			return;
		}
		button.value = canSaySaved ? __( 'Saved' ) : __( 'Save' );
		button.setAttribute(
			'aria-disabled',
			String( canSeeChanges && ! isChanged )
		);
		if ( status ) {
			status.textContent = isChanged
				? __( 'You have unsaved changes.' )
				: '';
		}
	};

	const update = () => {
		const current = getControls( container );
		const isDifferent =
			isOtherChanged ||
			Array.from( controls.keys() ).some(
				( control ) => ! control.isConnected
			) ||
			current.some(
				( control ) =>
					isKnownFieldChanged( control ) ??
					( ! control.disabled &&
						( control.type === 'hidden' ||
						// The editor writes its own version of the text when it starts.
						( controls.has( control ) &&
							control.closest( '.wp-editor-wrap' ) )
							? control.value !== controls.get( control )
							: ! controls.has( control ) ||
								! (
									isDefault( control ) ||
									hasFirstPassword( control )
								) ) )
			);
		if ( isDifferent !== isChanged ) {
			isChanged = isDifferent;
			canSaySaved &&= ! isChanged;
			show();
			onChange( isChanged );
		}
	};

	const onInput = ( { target }: Event ) => {
		if (
			target instanceof HTMLElement &&
			container.contains( target ) &&
			! target.closest( SAVED_BY_SCRIPTS ) &&
			target.closest( 'form' ) &&
			! target.matches( '[name]' )
		) {
			isOtherChanged = true;
		}
		update();
	};
	const onClick = ( event: MouseEvent ) => {
		if (
			event.target === button &&
			button?.getAttribute( 'aria-disabled' ) === 'true'
		) {
			event.preventDefault();
			event.stopImmediatePropagation();
		}
	};

	remember( initialValues );
	show();
	update();
	// What the scripts of the screen did until now is not a change of the user.
	const events = [ 'pointerdown', 'keydown' ];
	const observe = () =>
		observer.observe( container, {
			attributeFilter: [ 'value' ],
			childList: true,
			subtree: true,
		} );
	const onFirstUse = () => {
		events.forEach( ( name ) =>
			window.removeEventListener( name, onFirstUse, true )
		);
		if ( ! isChanged ) {
			remember();
		}
		observe();
	};
	const observer = new MutationObserver( update );
	if ( initialValues ) {
		observe();
	} else {
		events.forEach( ( name ) =>
			window.addEventListener( name, onFirstUse, true )
		);
	}
	window.addEventListener( 'input', onInput );
	window.addEventListener( 'change', update );
	window.addEventListener( 'click', update );
	window.addEventListener( 'keyup', update );
	window.addEventListener( 'click', onClick, true );
	return () => {
		observer.disconnect();
		events.forEach( ( name ) =>
			window.removeEventListener( name, onFirstUse, true )
		);
		window.removeEventListener( 'input', onInput );
		window.removeEventListener( 'change', update );
		window.removeEventListener( 'click', update );
		window.removeEventListener( 'keyup', update );
		window.removeEventListener( 'click', onClick, true );
	};
}
