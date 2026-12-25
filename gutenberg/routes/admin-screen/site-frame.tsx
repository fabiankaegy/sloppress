import { useCallback, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Keeps someone who follows a link in the preview. Links that lead somewhere else do nothing.
 *
 * @param doc        The page of the site.
 * @param previewUrl The URL of the site as a preview.
 */
export function keepPreview( doc: Document, previewUrl: string ) {
	const preview = new URL( previewUrl, doc.baseURI );
	for ( const link of doc.querySelectorAll< HTMLAnchorElement >(
		'a[href]'
	) ) {
		const url = new URL( link.href, doc.baseURI );
		if (
			url.origin !== preview.origin ||
			/\/wp-(admin|login)\b/.test( url.pathname )
		) {
			link.removeAttribute( 'href' );
			continue;
		}
		preview.searchParams.forEach( ( value, name ) =>
			url.searchParams.set( name, value )
		);
		link.href = url.href;
		link.removeAttribute( 'target' );
	}
}

/**
 * A page of the site, in a frame.
 *
 * @param props
 * @param props.url      The URL of the page as a preview. Links in it keep its arguments.
 * @param props.hidden   Whether something else shows in its place.
 * @param props.setFrame Gets the frame.
 * @param props.onLoad   Called with each page that someone opens in the frame.
 */
export function SiteFrame( {
	url,
	hidden,
	setFrame,
	onLoad,
}: {
	url: string;
	hidden?: boolean;
	setFrame: ( element: HTMLIFrameElement | null ) => void;
	onLoad?: ( doc: Document ) => void;
} ) {
	const [ frame, setFrameElement ] = useState< HTMLIFrameElement | null >(
		null
	);

	const ref = useCallback(
		( element: HTMLIFrameElement | null ) => {
			setFrameElement( element );
			setFrame( element );
		},
		[ setFrame ]
	);

	useEffect( () => {
		if ( ! frame ) {
			return;
		}
		const listener = () => {
			const doc = frame.contentDocument;
			if ( doc ) {
				keepPreview( doc, url );
				onLoad?.( doc );
			}
		};
		// It can be there before React is.
		if ( frame.contentDocument?.readyState === 'complete' ) {
			listener();
		}
		frame.addEventListener( 'load', listener );
		return () => frame.removeEventListener( 'load', listener );
	}, [ frame, url, onLoad ] );

	return (
		<iframe
			ref={ ref }
			src={ url }
			title={ __( 'Your site' ) }
			hidden={ hidden }
			// The page can not open windows, send forms or leave the frame.
			sandbox="allow-same-origin allow-scripts"
		/>
	);
}
