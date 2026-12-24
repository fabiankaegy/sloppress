import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { rememberServerHtml } from '@wordpress/routes-admin-app';

/**
 * Markup of the classic screen, which scripts of WordPress and plugins work with.
 *
 * React only adds it. `useAdminNavigation()` shows other versions of it, because it
 * knows whether one replaces everything, or what the user and scripts changed stays.
 *
 * @param props
 * @param props.html      The markup.
 * @param props.name      The name of the part, when a screen has several.
 * @param props.className More classes for the element.
 */
export function ServerHtml( {
	html,
	name,
	className,
}: {
	html: string;
	name?: string;
	className?: string;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ firstHtml ] = useState( html );
	useLayoutEffect( () => rememberServerHtml( ref.current! ), [] );
	return (
		<div
			ref={ ref }
			className={ `admin-app__server-html ${ className ?? '' }`.trim() }
			data-part={ name }
			suppressHydrationWarning
			dangerouslySetInnerHTML={ { __html: firstHtml } }
		/>
	);
}
