'use client';
/* eslint-disable no-restricted-syntax, @eslint-community/eslint-comments/disable-enable-pair -- Scripts of plugins know these IDs from the classic screen, and a page has one form. */

import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { CheckboxControl, InputControl, Notice, Stack } from '@wordpress/ui';
import { ServerHtml } from '../server-html';
import type { Screen } from '../types';
import { approveApplication, rejectApplication } from './authorization';
import { Section } from './section';
import type { Authorization } from './types';
/* eslint-disable @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import '../style.css';
import '../forms.css';
import './style.css';
/* eslint-enable @wordpress/no-non-module-stylesheet-imports */

type State =
	| { status: 'open' | 'busy' | 'rejected' }
	| { status: 'approved'; name: string; password: string };

/**
 * The new password. The server does not have it anymore.
 *
 * @param props
 * @param props.name       The name of the password.
 * @param props.password   The password.
 * @param props.profileUrl The URL of the application passwords of the user.
 */
function NewPassword( {
	name,
	password,
	profileUrl,
}: {
	name: string;
	password: string;
	profileUrl: string;
} ) {
	const ref = useRef< HTMLInputElement >( null );
	const [ isCopied, setIsCopied ] = useState( false );
	useEffect( () => ref.current?.select(), [] );
	const copy = async () => {
		ref.current?.select();
		try {
			await navigator.clipboard.writeText( password );
		} catch {
			// Browsers only have the clipboard on secure sites.
			ref.current?.ownerDocument.execCommand( 'copy' );
		}
		setIsCopied( true );
		speak(
			__( 'Application password has been copied to your clipboard.' )
		);
	};
	return (
		<Stack direction="column" gap="lg">
			<div className="admin-app__new-password">
				<InputControl
					ref={ ref }
					className="admin-app__code"
					label={ sprintf(
						/* translators: %s: Application name. */
						__( 'Your new password for %s is:' ),
						name
					) }
					description={ __(
						'Be sure to save this in a safe location. You will not be able to retrieve it.'
					) }
					value={ password }
					readOnly
				/>
				<WCButton
					__next40pxDefaultSize
					variant="secondary"
					onClick={ copy }
				>
					{ isCopied ? __( 'Copied!' ) : __( 'Copy' ) }
				</WCButton>
			</div>
			<div>
				<WCButton
					__next40pxDefaultSize
					variant="link"
					href={ profileUrl }
				>
					{ __( 'Manage application passwords' ) }
				</WCButton>
			</div>
		</Stack>
	);
}

/**
 * Asks whether an application may have access to the account of the user.
 *
 * @param props
 * @param props.screen  The data of the screen.
 * @param props.request What the application wants.
 */
export function AuthorizeScreen( {
	screen,
	request,
}: {
	screen: Screen;
	request: Authorization;
} ) {
	const admin = useAdminScreen( screen );
	const [ name, setName ] = useState( request.name );
	const [ isConfirmed, setIsConfirmed ] = useState( false );
	const [ state, setState ] = useState< State >( { status: 'open' } );
	const [ problem, setProblem ] = useState< string >();
	const { fields, sites } = screen.parts ?? {};
	const isBusy = state.status === 'busy';
	const isDone = state.status === 'approved' || state.status === 'rejected';
	const isDisabled = isBusy || ( !! request.confirmation && ! isConfirmed );

	let description: string | undefined;
	if ( state.status === 'approved' ) {
		description = __(
			'Enter this password in the application. It works until you revoke it in your profile.'
		);
	} else if ( ! isDone ) {
		description = request.question;
	}

	const approve = async () => {
		setState( { status: 'busy' } );
		setProblem( undefined );
		try {
			const password = await approveApplication( request, name );
			// Without it, the browser opens the application now.
			if ( password ) {
				setState( { status: 'approved', ...password } );
			}
		} catch ( error ) {
			setProblem( ( error as Error ).message );
			setState( { status: 'open' } );
		}
	};
	const reject = () => {
		rejectApplication( request );
		setState( { status: 'rejected' } );
	};

	return (
		<AdminScreen admin={ admin }>
			<form
				className="admin-app__content admin-app__form"
				onSubmit={ ( event ) => {
					event.preventDefault();
					if ( ! isDisabled && ! isDone ) {
						void approve();
					}
				} }
			>
				<div className="admin-app__sections">
					<Section
						title={ request.name || __( 'An application' ) }
						description={ description }
					>
						<Stack direction="column" gap="lg">
							<div className="admin-app__alert" role="alert">
								{ problem && (
									<Notice.Root intent="error">
										<Notice.Description>
											{ problem }
										</Notice.Description>
									</Notice.Root>
								) }
								{ state.status === 'rejected' && (
									<Notice.Root intent="info">
										<Notice.Description>
											{ __(
												'You have not approved this connection. No data has been shared with the application.'
											) }
										</Notice.Description>
									</Notice.Root>
								) }
							</div>
							{ state.status === 'approved' && (
								<NewPassword
									{ ...state }
									profileUrl={ request.profileUrl }
								/>
							) }
							{ ! isDone && (
								<>
									<InputControl
										id="app_name"
										className="admin-app__application-name"
										name="app_name"
										label={ request.nameLabel }
										value={ name }
										onChange={ ( { target } ) =>
											setName( target.value )
										}
										required
									/>
									{ sites && (
										<p
											dangerouslySetInnerHTML={ {
												__html: sites,
											} }
										/>
									) }
									{ fields && (
										<ServerHtml
											name="fields"
											html={ fields }
										/>
									) }
								</>
							) }
						</Stack>
					</Section>
					{ ! isDone && (
						<Section
							title={ __( 'What happens next' ) }
							description={ __(
								'The application only gets a password if you approve. You can revoke it in your profile at any time.'
							) }
						>
							<dl className="admin-app__outcomes">
								<dt>{ __( 'If you approve' ) }</dt>
								<dd>
									{ request.result }
									{ request.host && (
										<code>{ request.host }</code>
									) }
									{ request.caution }
									{ request.confirmation && (
										<CheckboxControl
											id="confirm_external_redirect"
											label={ request.confirmation }
											checked={ isConfirmed }
											onCheckedChange={ setIsConfirmed }
											required
										/>
									) }
								</dd>
								<dt>{ __( 'If you do not approve' ) }</dt>
								<dd>
									{ __(
										'The application gets nothing, and your account stays as it is.'
									) }
								</dd>
							</dl>
						</Section>
					) }
				</div>
				<div className="admin-app__form-footer admin-app__answers">
					{ isDone ? (
						<WCButton
							__next40pxDefaultSize
							variant="secondary"
							href={ request.dashboardUrl }
						>
							{ __( 'Go to dashboard' ) }
						</WCButton>
					) : (
						<>
							<WCButton
								__next40pxDefaultSize
								id="reject"
								variant="tertiary"
								disabled={ isBusy }
								accessibleWhenDisabled
								onClick={ reject }
							>
								{ __(
									'No, I do not approve of this connection'
								) }
							</WCButton>
							<WCButton
								__next40pxDefaultSize
								id="approve"
								type="submit"
								variant="primary"
								isBusy={ isBusy }
								disabled={ isDisabled }
								accessibleWhenDisabled
							>
								{ __( 'Yes, I approve of this connection' ) }
							</WCButton>
						</>
					) }
				</div>
			</form>
		</AdminScreen>
	);
}
