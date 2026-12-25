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
	let isOpening = false;

	if ( ! field ) {
		return;
	}

	// In the admin app, the media library is only there when someone needs it. See wp_admin_app_enqueue_media().
	const loadMedia = () => window.wpAdminAppListeners?.run( document.querySelector( 'template.wp-media-scripts' ) );
	chooseButton.addEventListener( 'pointerover', loadMedia, { once: true } );
	chooseButton.addEventListener( 'focus', loadMedia, { once: true } );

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

	chooseButton.addEventListener( 'click', async function() {
		if ( isOpening ) {
			return;
		}
		isOpening = true;
		await loadMedia();
		isOpening = false;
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
				const image = frame.state().get( 'selection' ).first().toJSON();
				const size = image.sizes && ( image.sizes.medium_large || image.sizes.full );
				show( image.id, size ? size.url : image.url );
			} );
		}
		frame.open();
	} );

	removeButton.addEventListener( 'click', function() {
		show( '', '' );
		chooseButton.focus();
	} );
}() );
