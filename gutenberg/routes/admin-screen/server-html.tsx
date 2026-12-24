import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import {
	rememberServerHtml,
	updateServerHtml,
} from '@wordpress/routes-admin-app';

/**
 * Markup of the classic screen, which scripts of WordPress and plugins work with.
 *
 * React does not touch it. When the server sends another version, only what is
 * different changes, so everything else keeps its listeners.
 *
 * @param props
 * @param props.html The markup.
 */
export function ServerHtml( { html }: { html: string } ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ firstHtml ] = useState( html );
	const lastHtmlRef = useRef( html );
	useLayoutEffect( () => rememberServerHtml( ref.current! ), [] );
	useLayoutEffect( () => {
		if ( ref.current && html !== lastHtmlRef.current ) {
			lastHtmlRef.current = html;
			updateServerHtml( ref.current, html );
		}
	}, [ html ] );
	return (
		<div
			ref={ ref }
			className="admin-app__server-html"
			suppressHydrationWarning
			dangerouslySetInnerHTML={ { __html: firstHtml } }
		/>
	);
}
