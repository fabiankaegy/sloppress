import { useEffect, useRef } from '@wordpress/element';
import type { AdminScreenState } from '@wordpress/routes-admin-app';
import { PluginLinks } from './directory/plugin-links';
import { ServerHtml } from './server-html';
import type { Screen } from './types';
import { useForms } from './use-forms';

/**
 * The content of a screen without a list, such as a form. PHP has put its fields into sections.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.admin  What `useAdminScreen()` returned.
 */
export function ServerContent( {
	screen,
	admin,
}: {
	screen: Screen;
	admin: AdminScreenState;
} ) {
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, admin );

	// The next step of a form, such as cropping an image, starts at the top.
	const titleRef = useRef( screen.title );
	useEffect( () => {
		if ( titleRef.current !== screen.title ) {
			titleRef.current = screen.title;
			ref.current?.closest( '.admin-app__page' )?.scrollTo( 0, 0 );
		}
	}, [ screen.title ] );

	return (
		<>
			<div
				ref={ ref }
				className={ `admin-app__content is-${ screen.kind }` }
			>
				<ServerHtml html={ screen.html } />
			</div>
			<PluginLinks admin={ admin } />
		</>
	);
}
