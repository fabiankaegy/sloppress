'use client';

import { useRef } from '@wordpress/element';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { ServerHtml } from './server-html';
import { getNavigation } from './tabs';
import type { Screen } from './types';
import { useForms } from './use-forms';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';
import './content.css';
import './core-pages.css';
import './dashboard.css';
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

	return (
		<AdminScreen admin={ admin } navigation={ getNavigation( screen ) }>
			<div
				ref={ ref }
				className={ `admin-app__content is-${ screen.kind }` }
			>
				<ServerHtml html={ screen.html } />
			</div>
		</AdminScreen>
	);
}
