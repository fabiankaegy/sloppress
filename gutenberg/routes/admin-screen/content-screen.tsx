'use client';

import { useEffect, useRef } from '@wordpress/element';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { PluginLinks } from './directory/plugin-links';
import { ServerHtml } from './server-html';
import { getNavigation } from './tabs';
import type { Screen } from './types';
import { useForms } from './use-forms';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';
import './forms.css';
import './content.css';
import './core-pages.css';
import './directory/style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

/**
 * A screen without a list, such as a form. PHP has put its fields into sections.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function ContentScreen( { screen }: { screen: Screen } ) {
	const admin = useAdminScreen( screen );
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
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<div
				ref={ ref }
				className={ `admin-app__content is-${ screen.kind }` }
			>
				<ServerHtml html={ screen.html } />
			</div>
			<PluginLinks admin={ admin } />
		</AdminScreen>
	);
}
