/**
 * Creates and uses passkeys, for the login and for the settings of two-factor authentication.
 *
 * A form with `<input type="hidden" name="passkey" data-passkey="…">` asks for a passkey when it is sent. The server
 * checks the answer, see `WP_Passkeys`.
 *
 * @output wp-includes/js/wp-passkeys.js
 */

/* global wpPasskeys */

( function() {
	const { __ } = wp.i18n;

	/** After this time, the server does not take the answer anymore. It is a bit shorter than there. */
	const LASTS = 12 * 60 * 1000;

	const toBytes = ( text ) => Uint8Array.from( window.atob( text.replace( /-/g, '+' ).replace( /_/g, '/' ) ), ( letter ) => letter.charCodeAt( 0 ) );

	const toText = ( buffer ) => window.btoa( Array.from( new Uint8Array( buffer ), ( byte ) => String.fromCharCode( byte ) ).join( '' ) ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );

	const isSupported = () => !! ( window.isSecureContext && window.PublicKeyCredential && navigator.credentials );

	/**
	 * Gets what the server asks.
	 *
	 * @param {string} purpose What for: `create`, `setup`, `login`, `step` or `confirm`.
	 */
	async function ask( purpose ) {
		const response = await window.fetch( wpPasskeys.url, {
			method: 'POST',
			credentials: 'same-origin',
			body: new URLSearchParams( { purpose } )
		} );
		const { success, data } = await response.json();
		if ( ! success ) {
			throw new Error( 'No question' );
		}
		return data;
	}

	/**
	 * Uses a passkey.
	 *
	 * @param {Object} question From ask().
	 * @param {Object} options  More options for the browser.
	 * @return {Promise<Object>} The answer for the server.
	 */
	async function get( question, options = {} ) {
		const { id, response } = await navigator.credentials.get( {
			...options,
			publicKey: {
				challenge: toBytes( question.challenge ),
				rpId: question.domain,
				allowCredentials: question.ids.map( ( name ) => ( { type: 'public-key', id: toBytes( name ) } ) ),
				userVerification: 'required'
			}
		} );
		return {
			id,
			clientDataJSON: toText( response.clientDataJSON ),
			authenticatorData: toText( response.authenticatorData ),
			signature: toText( response.signature ),
			userHandle: response.userHandle ? toText( response.userHandle ) : ''
		};
	}

	/**
	 * Creates a passkey.
	 *
	 * @param {Object} question From ask().
	 * @return {Promise<Object>} The answer for the server.
	 */
	async function create( question ) {
		const { response } = await navigator.credentials.create( {
			publicKey: {
				challenge: toBytes( question.challenge ),
				rp: { id: question.domain, name: question.site || question.domain },
				user: { id: toBytes( question.user ), name: question.name, displayName: question.label },
				pubKeyCredParams: [ -7, -257 ].map( ( alg ) => ( { type: 'public-key', alg } ) ),
				excludeCredentials: question.ids.map( ( id ) => ( { type: 'public-key', id: toBytes( id ) } ) ),
				authenticatorSelection: { residentKey: 'required', requireResidentKey: true, userVerification: 'required' },
				attestation: 'none'
			}
		} );
		return {
			clientDataJSON: toText( response.clientDataJSON ),
			authenticatorData: toText( response.getAuthenticatorData() ),
			publicKey: toText( response.getPublicKey() ),
			algorithm: response.getPublicKeyAlgorithm()
		};
	}

	/**
	 * Says why something did not work. The browser has shown its own dialog before, and does not say more.
	 *
	 * @param {Error} error The error of the browser.
	 */
	const getMessage = ( error ) => 'InvalidStateError' === error.name ?
		__( 'This device has a passkey for your account already.' ) :
		__( 'No passkey was used. Please try again, or choose another way.' );

	/**
	 * Asks for a passkey before a form is sent.
	 *
	 * @param {HTMLInputElement} field The hidden field.
	 */
	function connect( field ) {
		const form = field.form;
		const purpose = field.dataset.passkey;
		const message = form.querySelector( '.passkey-message' );
		const say = ( text ) => {
			message.textContent = text;
			message.hidden = ! text;
		};
		if ( ! isSupported() ) {
			if ( 'login' !== purpose ) {
				say( __( 'This browser can not use passkeys. Please choose another way.' ) );
			}
			return;
		}
		form.hidden = false;

		let question;
		let time = 0;
		let autofill;
		let isBusy = false;

		// Browsers want to show their dialog right after the click, so the question is here before that.
		const prepare = () => {
			time = Date.now();
			question = ask( purpose );
			question.catch( () => {
				time = 0;
			} );
			return question;
		};
		const isOld = () => Date.now() - time > LASTS;
		const send = ( answer ) => {
			field.value = JSON.stringify( answer );
			const remember = document.getElementById( 'rememberme' );
			if ( form.elements.rememberme && remember ) {
				form.elements.rememberme.value = remember.checked ? remember.value : '';
			}
			form.submit();
		};

		form.addEventListener( 'submit', async ( event ) => {
			event.preventDefault();
			if ( isBusy ) {
				return;
			}
			isBusy = true;
			say( '' );
			autofill?.abort();
			try {
				const use = 'setup' === purpose ? create : get;
				send( await use( await ( isOld() ? prepare() : question ) ) );
			} catch ( error ) {
				say( getMessage( error ) );
				offerInField();
			}
			isBusy = false;
		} );

		/**
		 * Lets the browser offer passkeys in the field for the name, next to saved passwords.
		 */
		async function offerInField() {
			const name = document.getElementById( 'user_login' );
			if ( 'login' !== purpose || ! name || ! await window.PublicKeyCredential.isConditionalMediationAvailable?.() ) {
				return;
			}
			name.autocomplete = 'username webauthn';
			autofill?.abort();
			const controller = new window.AbortController();
			autofill = controller;
			// Someone can leave the page open for hours.
			const timer = setTimeout( () => {
				prepare();
				offerInField();
			}, LASTS );
			controller.signal.addEventListener( 'abort', () => clearTimeout( timer ) );
			try {
				send( await get( await question, { mediation: 'conditional', signal: controller.signal } ) );
			} catch ( error ) {
				// Nobody has chosen one.
			}
		}

		// A computer that slept did not count the time.
		document.addEventListener( 'visibilitychange', () => {
			if ( ! document.hidden && isOld() && ! isBusy ) {
				prepare();
				offerInField();
			}
		} );
		prepare();
		offerInField();
	}

	wp.passkeys = { ask, create, get, getMessage, isSupported };
	document.querySelectorAll( '[data-passkey]' ).forEach( connect );
}() );
