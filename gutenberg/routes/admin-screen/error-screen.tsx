import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	AdminScreen,
	AppButton,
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
							<AppButton
								key={ url }
								variant="primary"
								href={ url }
							>
								{ label }
							</AppButton>
						) ) }
						<AppButton
							variant="secondary"
							disabled={ ! canGoBack }
							accessibleWhenDisabled
							onClick={ () => window.history.back() }
						>
							{ __( 'Go back' ) }
						</AppButton>
						<AppButton variant="secondary" href={ homeUrl }>
							{ __( 'Go to Dashboard' ) }
						</AppButton>
					</Stack>
				</div>
			</div>
		</AdminScreen>
	);
}
