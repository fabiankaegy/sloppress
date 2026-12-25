import { __ } from '@wordpress/i18n';
import type { Authorization } from './types';

type Request = { name: string; app_id?: string };
type Response = { name: string; password: string };

interface JQueryRequest {
	responseJSON?: { code?: string; message?: string };
	done: (
		callback: (
			response: Response,
			textStatus: string,
			jqXHR: JQueryRequest
		) => void
	) => JQueryRequest;
	fail: (
		callback: (
			jqXHR: JQueryRequest,
			textStatus: string,
			errorThrown: string
		) => void
	) => JQueryRequest;
}

/** The scripts of the page. Plugins listen to the hooks, and get the request of jQuery with them. */
const getWp = () =>
	(
		window as unknown as {
			wp: {
				apiRequest: ( options: object ) => JQueryRequest;
				hooks: {
					applyFilters: (
						name: string,
						request: Request,
						context: object
					) => Request;
					doAction: ( name: string, ...args: unknown[] ) => void;
				};
			};
		}
	 ).wp;

/**
 * What the hooks say about the request. The names are the ones of `auth-app.js`.
 *
 * @param request            The request of the application.
 * @param request.userLogin
 * @param request.successUrl
 */
const getContext = ( { userLogin, successUrl }: Authorization ) => ( {
	userLogin,
	successUrl,
} );

/**
 * Creates a password for an application, like `auth-app.js` does it.
 *
 * @param request The request of the application.
 * @param name    The name of the password.
 * @return The password for the user, or undefined when the browser opens the application with it.
 */
export async function approveApplication(
	request: Authorization,
	name: string
): Promise< Response | undefined > {
	const { hooks, apiRequest } = getWp();
	const data = hooks.applyFilters(
		'wp_application_passwords_approve_app_request',
		{ name, ...( request.appId && { app_id: request.appId } ) },
		getContext( request )
	);
	const response = await new Promise< Response >( ( resolve, reject ) =>
		apiRequest( {
			path: '/wp/v2/users/me/application-passwords?_locale=user',
			method: 'POST',
			data,
		} )
			.done( ( ...args ) => {
				hooks.doAction(
					'wp_application_passwords_approve_app_request_success',
					...args
				);
				resolve( args[ 0 ] );
			} )
			.fail( ( jqXHR, textStatus, errorThrown ) => {
				const error = jqXHR.responseJSON ?? null;
				hooks.doAction(
					'wp_application_passwords_approve_app_request_error',
					error,
					textStatus,
					errorThrown,
					jqXHR
				);
				if ( error?.code === 'two_factor_needed' ) {
					// The page asks for the code when it opens.
					window.location.reload();
				}
				reject(
					new Error(
						error?.message ||
							errorThrown ||
							__(
								'The server could not be reached. Check your connection and try again.'
							)
					)
				);
			} )
	);

	const { successUrl, siteUrl, userLogin } = request;
	if ( ! successUrl ) {
		return response;
	}
	// The application reads the URL, so it has to be the one of `auth-app.js`.
	window.location.assign(
		`${ successUrl }${ successUrl.includes( '?' ) ? '&' : '?' }` +
			[
				[ 'site_url', siteUrl ],
				[ 'user_login', userLogin ],
				[ 'password', response.password ],
			]
				.map(
					( [ key, value ] ) =>
						`${ key }=${ encodeURIComponent( value ) }`
				)
				.join( '&' )
	);
	return undefined;
}

/**
 * Tells plugins that the user does not want the application.
 *
 * @param request The request of the application.
 */
export const rejectApplication = ( request: Authorization ) =>
	getWp().hooks.doAction(
		'wp_application_passwords_reject_app',
		getContext( request )
	);
