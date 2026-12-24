/**
 * Shows a page as with the dark or light mode of the system. Browsers have no way to ask for that in a frame, so this
 * changes the conditions in the styles, and what `matchMedia()` says.
 */
window.setColorScheme = ( scheme ) => {
	const change = ( text ) => text.replace( /\(\s*prefers-color-scheme\s*:\s*(dark|light)\s*\)/g, ( _, value ) => ( value === scheme ? '(min-width: 0px)' : '(max-width: 0px)' ) );
	const isAbout = ( media ) => media?.mediaText.includes( 'prefers-color-scheme' );
	const visit = ( sheet ) => {
		if ( isAbout( sheet.media ) ) {
			sheet.media.mediaText = change( sheet.media.mediaText );
		}
		let rules = [];
		try {
			rules = sheet.cssRules ?? [];
		} catch {
			// Nobody can read the styles of another website.
		}
		for ( const rule of rules ) {
			visit( rule.styleSheet ?? rule );
		}
	};
	const known = new WeakSet();
	const connect = ( view ) => {
		// The frame of the editor gets another document after its first one.
		const { document } = view;
		if ( known.has( document ) ) {
			return;
		}
		known.add( document );
		const matchMedia = view.matchMedia.bind( view );
		view.matchMedia = ( query ) => matchMedia( change( query ) );
		const update = () => {
			[ ...document.styleSheets ].forEach( visit );
			document.querySelectorAll( 'source[media*="prefers-color-scheme"]' ).forEach( ( source ) => ( source.media = change( source.media ) ) );
			const root = document.documentElement;
			if ( view.getComputedStyle( root ).colorScheme.includes( 'light dark' ) || view.getComputedStyle( root ).colorScheme.includes( 'dark light' ) ) {
				root.style.colorScheme = scheme;
			}
			document.querySelectorAll( 'iframe[name="editor-canvas"]' ).forEach( ( frame ) => {
				if ( frame.contentDocument?.head ) {
					connect( frame.contentWindow );
				}
			} );
		};
		new view.MutationObserver( update ).observe( document, { childList: true, subtree: true } );
		// Stylesheets and the frame of the editor have their content later.
		document.addEventListener( 'load', update, true );
		update();
	};
	connect( window );
};
