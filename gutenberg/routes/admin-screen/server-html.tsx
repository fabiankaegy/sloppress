import { useLayoutEffect, useRef } from '@wordpress/element';
import {
	placePrinted,
	rememberServerHtml,
} from '@wordpress/routes-admin-app';

/**
 * Markup of the classic screen, which scripts of WordPress and plugins work with.
 *
 * PHP has printed it in the page already, so its elements only move here. For a screen that opens later,
 * this adds it once. `useAdminNavigation()` shows other versions of it, because it knows whether one
 * replaces everything, or what the user and scripts changed stays.
 *
 * @param props
 * @param props.html      The markup.
 * @param props.name      The name of the part, when a screen has several.
 * @param props.className More classes for the element.
 */
export function ServerHtml( {
	html,
	name = '',
	className,
}: {
	html: string;
	name?: string;
	className?: string;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const htmlRef = useRef( html );
	useLayoutEffect( () => {
		const element = ref.current!;
		if ( ! placePrinted( name, element ) ) {
			element.innerHTML = htmlRef.current;
		}
		rememberServerHtml( element );
	}, [ name ] );
	return (
		<div
			ref={ ref }
			className={ `admin-app__server-html ${ className ?? '' }`.trim() }
			data-part={ name }
		/>
	);
}
