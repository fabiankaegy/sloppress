/**
 * Handles the logo of the site in the general settings.
 *
 * @output wp-admin/js/site-logo.js
 */

( function() {
	const field = document.getElementById( 'site_logo' );
	const preview = document.getElementById( 'site-logo-preview' );
	const chooseButton = document.getElementById( 'choose-site-logo' );
	const removeButton = document.getElementById( 'remove-site-logo' );
	let frame;

	if ( ! field ) {
		return;
	}

	/**
	 * Shows a logo, or that there is none.
	 *
	 * @param {string|number} id  The ID of the image, or an empty string.
	 * @param {string}        url The URL of the image.
	 */
	function show( id, url ) {
		field.value = id;
		preview.querySelector( 'img' ).src = url;
		preview.classList.toggle( 'hidden', ! id );
		removeButton.classList.toggle( 'hidden', ! id );
		chooseButton.textContent = id ? chooseButton.dataset.change : chooseButton.dataset.choose;
	}

	/**
	 * Shows the logo that someone chose.
	 *
	 * @param {Object} image The image, with its sizes.
	 */
	function showImage( image ) {
		const size = image.sizes && ( image.sizes.medium_large || image.sizes.full );
		show( image.id, size ? size.url : image.url );
	}

	for ( const type of [ 'pointerenter', 'focus' ] ) {
		chooseButton.addEventListener( type, () => window.wp.chooseImage?.preload() );
	}
	chooseButton.addEventListener( 'click', async function() {
		if ( window.wp.chooseImage ) {
			const image = await window.wp.chooseImage( {
				button: chooseButton,
				title: chooseButton.dataset.choose,
				buttonLabel: chooseButton.dataset.select,
				value: Number( field.value ) || undefined,
			} );
			if ( image ) {
				showImage( image );
			}
			return;
		}

		// A plugin changes the dialog from before, so this site has that one.
		if ( ! frame ) {
			frame = window.wp.media( {
				title: chooseButton.dataset.choose,
				button: { text: chooseButton.dataset.select },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'open', function() {
				const current = field.value && window.wp.media.attachment( field.value );
				if ( current ) {
					current.fetch();
					frame.content.mode( 'browse' );
				}
				frame.state().get( 'selection' ).reset( current ? [ current ] : [] );
			} );
			frame.on( 'select', function() {
				showImage( frame.state().get( 'selection' ).first().toJSON() );
			} );
		}
		frame.open();
	} );

	removeButton.addEventListener( 'click', function() {
		show( '', '' );
		chooseButton.focus();
	} );
}() );
