'use client';

import { useRef } from '@wordpress/element';
import {
	AdminScreen,
	useAdminNavigation,
	useSnackbars,
} from '@wordpress/routes-admin-app';
import { ServerHtml } from './server-html';
import { getNavigation } from './tabs';
import type { Screen } from './types';
import { useForms } from './use-forms';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

/**
 * A screen without a list, such as a form. PHP has put its fields into sections.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function ContentScreen( { screen }: { screen: Screen } ) {
	const messages = useSnackbars();
	const { submit, isNavigating } = useAdminNavigation( screen, {
		onMessage: messages.addSnackbar,
	} );
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, submit );

	return (
		<AdminScreen
			data={ screen }
			navigation={ getNavigation( screen ) }
			isNavigating={ isNavigating }
			messages={ messages }
		>
			<div ref={ ref } className="admin-app__content">
				<ServerHtml html={ screen.html } />
			</div>
		</AdminScreen>
	);
}
