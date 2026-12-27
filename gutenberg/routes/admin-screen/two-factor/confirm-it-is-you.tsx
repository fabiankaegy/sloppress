import { Button as WCButton, Modal } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { InputControl, Notice, Stack, Text } from '@wordpress/ui';
import { confirmSession, getPasskeys, sendCode } from './functions';
import { BrowserError, getMessage } from './messages';
import type { TwoFactorData } from './types';

/**
 * Asks for a code before someone changes something, when the last one is some time ago. Someone who
 * turns it on has none, and enters the password.
 *
 * @param props
 * @param props.noCode         What to do instead, when there is nothing to confirm it with.
 * @param props.hasFactor      Whether they have a second factor.
 * @param props.canUsePassword Whether the password is enough without one.
 * @param props.hasPasskey     Whether one of them is a passkey.
 * @param props.onConfirmed    Goes on.
 * @param props.onClose        Closes the dialog.
 */
export function ConfirmItIsYou( {
	noCode,
	hasFactor,
	canUsePassword,
	hasPasskey,
	onConfirmed,
	onClose,
}: {
	noCode: TwoFactorData[ 'noCode' ];
	hasFactor: boolean;
	canUsePassword: boolean;
	hasPasskey: boolean;
	onConfirmed: () => void;
	onClose: () => void;
} ) {
	const [ code, setCode ] = useState( '' );
	const [ problem, setProblem ] = useState< string >();
	const [ isBusy, setIsBusy ] = useState( false );
	const [ way, setWay ] = useState< 'password' | 'email' | null >(
		canUsePassword ? 'password' : null
	);
	const passkeys = hasPasskey ? getPasskeys() : undefined;
	// Browsers want to show their dialog right after the click, so the question is here before that.
	const [ question, setQuestion ] = useState< Promise< object > >();
	const askAgain = () => {
		const next = getPasskeys()?.ask( 'confirm' );
		next?.catch( () => {} );
		setQuestion( next );
	};
	useEffect( () => {
		if ( hasPasskey ) {
			askAgain();
		}
	}, [ hasPasskey ] );
	const run = async ( action: () => Promise< unknown > ) => {
		setIsBusy( true );
		setProblem( undefined );
		try {
			await action();
		} catch ( error ) {
			setProblem( getMessage( error ) );
		}
		setIsBusy( false );
	};
	const sendText = canUsePassword
		? __( 'Send a code by email instead' )
		: __( 'Send a code by email' );
	if ( noCode ) {
		return (
			<Modal
				title={ __( 'Confirm that it is you' ) }
				size="small"
				onRequestClose={ onClose }
			>
				<p>{ noCode.text }</p>
				<div className="two-factor__dialog-actions">
					<WCButton
						variant="tertiary"
						__next40pxDefaultSize
						onClick={ onClose }
					>
						{ __( 'Cancel' ) }
					</WCButton>
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						href={ noCode.url }
					>
						{ __( 'Log out' ) }
					</WCButton>
				</div>
			</Modal>
		);
	}
	return (
		<Modal
			title={ __( 'Confirm that it is you' ) }
			size="small"
			focusOnMount="firstInputElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ ( event ) => {
					event.preventDefault();
					void run( async () => {
						await confirmSession( code, way ?? 'password' );
						onConfirmed();
					} );
				} }
			>
				<Stack direction="column" gap="lg">
					{ problem && (
						<Notice.Root intent="error">
							<Notice.Description>{ problem }</Notice.Description>
						</Notice.Root>
					) }
					{ passkeys && (
						<WCButton
							variant="secondary"
							className="two-factor__use-passkey"
							__next40pxDefaultSize
							disabled={ isBusy || ! question }
							accessibleWhenDisabled
							onClick={ () =>
								run( async () => {
									const answer = await passkeys
										.get( await question! )
										.catch( ( error ) => {
											askAgain();
											throw new BrowserError(
												passkeys.getMessage( error )
											);
										} );
									try {
										await confirmSession(
											JSON.stringify( answer ),
											'passkey'
										);
									} catch ( error ) {
										askAgain();
										throw error;
									}
									onConfirmed();
								} )
							}
						>
							{ __( 'Use a passkey' ) }
						</WCButton>
					) }
					{ hasFactor && (
						<InputControl
							label={ __( 'Authentication code' ) }
							description={ __(
								'From your authenticator app. A recovery code works too.'
							) }
							className="two-factor__code"
							value={ code }
							onValueChange={ setCode }
							autoComplete="one-time-code"
							disabled={ isBusy }
						/>
					) }
					{ ! hasFactor && ! way && (
						<Text>
							{ __(
								'This site requires two-factor authentication for your role. Your password alone is not enough to set it up, because somebody else could have it.'
							) }
						</Text>
					) }
					{ ! hasFactor && way === 'password' && (
						<InputControl
							key="password"
							type="password"
							label={ __( 'Password' ) }
							description={ __(
								'The one that you log in with. So nobody else can change this from your account.'
							) }
							value={ code }
							onValueChange={ setCode }
							autoComplete="current-password"
							disabled={ isBusy }
						/>
					) }
					{ ! hasFactor && way === 'email' && (
						<InputControl
							key="email"
							label={ __( 'Code' ) }
							description={ __(
								'It is in the email that you just got, and works for 10 minutes.'
							) }
							className="two-factor__code"
							value={ code }
							onValueChange={ setCode }
							inputMode="numeric"
							autoComplete="one-time-code"
							disabled={ isBusy }
						/>
					) }
					{ ! hasFactor && (
						<WCButton
							variant="link"
							disabled={ isBusy }
							accessibleWhenDisabled
							onClick={ () =>
								run( async () => {
									await sendCode();
									setCode( '' );
									setWay( 'email' );
								} )
							}
						>
							{ way === 'email'
								? __( 'Send a new code' )
								: sendText }
						</WCButton>
					) }
					<div className="two-factor__dialog-actions">
						<WCButton
							variant="tertiary"
							__next40pxDefaultSize
							onClick={ onClose }
						>
							{ __( 'Cancel' ) }
						</WCButton>
						<WCButton
							variant="primary"
							type="submit"
							__next40pxDefaultSize
							isBusy={ isBusy }
							disabled={ isBusy || ! code.trim() }
							accessibleWhenDisabled
						>
							{ __( 'Continue' ) }
						</WCButton>
					</div>
				</Stack>
			</form>
		</Modal>
	);
}
