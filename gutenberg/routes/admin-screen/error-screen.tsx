import { Button as WCButton } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	useAdminScreen,
	type ScreenData,
} from '@wordpress/routes-admin-app';
import { Stack } from '@wordpress/ui';

/** What `wp_admin_app_read_error()` returns. */
export interface AdminError {
	title: string;
	html: string;
	actions: { label: string; url: string }[];
	/** The URL of the dashboard. */
	homeUrl: string;
}

/**
 * The page for an error, such as when the user is not allowed to see a screen.
 *
 * @param props
 * @param props.screen The data of every screen.
 * @param props.error  The error.
 */
export function ErrorScreen( {
	screen,
	error: { html, actions, homeUrl },
}: {
	screen: ScreenData;
	error: AdminError;
} ) {
	const admin = useAdminScreen( screen );
	// Only the browser knows whether there is a page before this one.
	const [ canGoBack, setCanGoBack ] = useState( false );
	useEffect( () => setCanGoBack( window.history.length > 1 ), [] );
	return (
		<AdminScreen admin={ admin }>
			<div className="admin-app__sections">
				<div className="admin-app__error">
					{ html && (
						<div
							className="admin-app__error-message"
							dangerouslySetInnerHTML={ { __html: html } }
						/>
					) }
					<Stack
						className="admin-app__error-actions"
						direction="row"
						gap="sm"
						wrap="wrap"
					>
						{ actions.map( ( { label, url } ) => (
							<WCButton
								key={ url }
								__next40pxDefaultSize
								variant="primary"
								href={ url }
							>
								{ label }
							</WCButton>
						) ) }
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							disabled={ ! canGoBack }
							accessibleWhenDisabled
							onClick={ () => window.history.back() }
						>
							{ __( 'Go back' ) }
						</WCButton>
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							href={ homeUrl }
						>
							{ __( 'Go to Dashboard' ) }
						</WCButton>
					</Stack>
				</div>
			</div>
		</AdminScreen>
	);
}
