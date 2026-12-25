import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Icon, key, mobile, shield } from '@wordpress/icons';
import {
	AdminScreen,
	RequestError,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Badge, InputControl, Notice, Stack } from '@wordpress/ui';
import type { ReactNode } from 'react';
import { ConfirmDialog } from '../confirm-dialog';
import {
	confirmApp,
	confirmSession,
	createCodes,
	resetUser,
	turnOff,
} from './functions';
import { RecoveryCodes } from './recovery-codes';
import { SetupApp } from './setup-app';
import type { TwoFactorData } from './types';

const getMessage = ( error: unknown ) =>
	error instanceof RequestError
		? error.message
		: __( 'That did not work. Please try again.' );

const getAppText = ( {
	created,
	used,
}: NonNullable< TwoFactorData[ 'app' ] > ) =>
	used
		? sprintf(
				/* translators: 1: Date, 2: Time, such as "2 hours". */
				__( 'Set up on %1$s. Last used %2$s ago.' ),
				created,
				used
			)
		: /* translators: %s: Date. */
			sprintf( __( 'Set up on %s. Not used yet.' ), created );

function getNoCodesText( isSelf: boolean, isOn: boolean ) {
	if ( ! isSelf ) {
		return __( 'There are none.' );
	}
	return isOn
		? __( 'For when you do not have your phone. You have none yet.' )
		: __(
				'For when you do not have your phone. You get them when you set up the app.'
			);
}

/**
 * One thing that someone can log in with.
 *
 * @param props
 * @param props.icon     The icon.
 * @param props.title    What it is.
 * @param props.badge    Its state, when it is special.
 * @param props.text     What is known about it.
 * @param props.children The buttons.
 */
function Factor( {
	icon,
	title,
	badge,
	text,
	children,
}: {
	icon: React.JSX.Element;
	title: string;
	badge?: ReactNode;
	text: string;
	children?: ReactNode;
} ) {
	return (
		<li className="two-factor__factor">
			<span className="two-factor__icon">
				<Icon icon={ icon } />
			</span>
			<div className="two-factor__factor-text">
				<h3>
					{ title } { badge }
				</h3>
				<p>{ text }</p>
			</div>
			<div className="two-factor__factor-actions">{ children }</div>
		</li>
	);
}

/**
 * Asks for a code before someone changes something, when the last one is some time ago.
 *
 * @param props
 * @param props.onConfirmed Goes on.
 * @param props.onClose     Closes the dialog.
 */
function ConfirmItIsYou( {
	onConfirmed,
	onClose,
}: {
	onConfirmed: () => void;
	onClose: () => void;
} ) {
	const [ code, setCode ] = useState( '' );
	const [ problem, setProblem ] = useState< string >();
	const [ isBusy, setIsBusy ] = useState( false );
	return (
		<Modal
			title={ __( 'Confirm that it is you' ) }
			size="small"
			focusOnMount="firstInputElement"
			onRequestClose={ onClose }
		>
			<form
				onSubmit={ async ( event ) => {
					event.preventDefault();
					setIsBusy( true );
					try {
						await confirmSession( code );
						onConfirmed();
					} catch ( error ) {
						setProblem( getMessage( error ) );
						setIsBusy( false );
					}
				} }
			>
				<Stack direction="column" gap="lg">
					{ problem && (
						<Notice.Root intent="error">
							<Notice.Description>{ problem }</Notice.Description>
						</Notice.Root>
					) }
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

/**
 * Two-factor authentication of a user: what is set up, and next to that what someone sets up.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function TwoFactorScreen( { screen }: { screen: TwoFactorData } ) {
	const { app, recovery, isSelf, isConfirmed, userId, userName } = screen;
	const admin = useAdminScreen( screen );
	const { change, isChanging } = admin;
	const [ isSettingUp, setIsSettingUp ] = useState( false );
	const [ codes, setCodes ] = useState< string[] | null >( null );
	const [ problem, setProblem ] = useState< string | null >( null );
	const [ question, setQuestion ] = useState< 'codes' | 'off' | null >(
		null
	);
	const [ next, setNext ] = useState< ( () => void ) | null >( null );

	/** Asks for a code first, when that is needed. */
	const confirmed = ( run: () => void ) =>
		isConfirmed ? run() : setNext( () => run );

	const openSetup = () => {
		setProblem( null );
		setIsSettingUp( true );
	};
	const setUp = ( code: string ) =>
		change( async () => {
			setProblem( null );
			try {
				const newCodes = await confirmApp( code );
				setIsSettingUp( false );
				setCodes( newCodes.length ? newCodes : null );
			} catch ( error ) {
				setProblem( getMessage( error ) );
				return undefined;
			}
			return {
				content: app
					? __( 'The new app works now.' )
					: __( 'Two-factor authentication is on.' ),
				isVisible: true,
			};
		} );

	const isOn = !! app;
	let sentence: string = __(
		'A stolen password is enough to get into your account. With two-factor authentication, WordPress also asks for a code from your phone.'
	);
	if ( ! isSelf ) {
		sentence = isOn
			? __(
					'They need a code from their phone to log in. If they have lost it, you can turn this off. They can then log in with their password, and set it up again.'
				)
			: __(
					'They only need their password to log in. Only they can set it up, in their profile.'
				);
	} else if ( isOn ) {
		sentence = __(
			'After your password, WordPress asks for a code from your phone.'
		);
	}

	return (
		<AdminScreen
			admin={ admin }
			panels={
				( codes && (
					<RecoveryCodes
						codes={ codes }
						onDone={ () => setCodes( null ) }
					/>
				) ) ||
				( isSettingUp && (
					<SetupApp
						isReplacing={ isOn }
						problem={ problem }
						isBusy={ isChanging }
						onConfirm={ setUp }
						onClose={ () => setIsSettingUp( false ) }
					/>
				) )
			}
		>
			<div className="two-factor">
				<div className={ `two-factor__state${ isOn ? ' is-on' : '' }` }>
					<span className="two-factor__icon">
						<Icon icon={ shield } />
					</span>
					<div>
						<h2>
							{ isOn
								? __( 'Two-factor authentication is on' )
								: __( 'Two-factor authentication is off' ) }
						</h2>
						<p>{ sentence }</p>
					</div>
				</div>
				{ app?.isBroken && (
					<Notice.Root intent="warning">
						<Notice.Description>
							{ isSelf
								? __(
										'The codes of your app do not work anymore, because the security keys of this site have changed. Until you set the app up again, you get a code by email.'
									)
								: __(
										'The codes of their app do not work anymore, because the security keys of this site have changed. They get a code by email until they set it up again.'
									) }
						</Notice.Description>
					</Notice.Root>
				) }
				{ ( isSelf || isOn ) && (
					<ul className="two-factor__factors">
						<Factor
							icon={ mobile }
							title={ __( 'Authenticator app' ) }
							badge={
								app?.isBroken && (
									<Badge intent="medium">
										{ __( 'Does not work' ) }
									</Badge>
								)
							}
							text={
								app
									? getAppText( app )
									: __(
											'An app on your phone shows a new code every 30 seconds.'
										)
							}
						>
							{ isSelf && (
								<WCButton
									variant={ isOn ? 'secondary' : 'primary' }
									size="compact"
									aria-expanded={ isSettingUp }
									disabled={ !! codes }
									accessibleWhenDisabled
									onClick={ () => confirmed( openSetup ) }
								>
									{ isOn ? __( 'Replace' ) : __( 'Set up' ) }
								</WCButton>
							) }
						</Factor>
						<Factor
							icon={ key }
							title={ __( 'Recovery codes' ) }
							badge={
								recovery &&
								recovery.left <= 2 && (
									<Badge intent="medium">
										{ recovery.left
											? __( 'Almost used up' )
											: __( 'Used up' ) }
									</Badge>
								)
							}
							text={
								recovery
									? sprintf(
											/* translators: 1: Number of codes, 2: Number of all codes, 3: Date. */
											_n(
												'%1$d of %2$d left. Created on %3$s.',
												'%1$d of %2$d left. Created on %3$s.',
												recovery.left
											),
											recovery.left,
											recovery.total,
											recovery.created
										)
									: getNoCodesText( isSelf, isOn )
							}
						>
							{ isSelf && isOn && (
								<WCButton
									variant="secondary"
									size="compact"
									disabled={ !! codes }
									accessibleWhenDisabled
									onClick={ () =>
										confirmed( () =>
											setQuestion( 'codes' )
										)
									}
								>
									{ __( 'Create new codes' ) }
								</WCButton>
							) }
						</Factor>
					</ul>
				) }
				{ isOn && (
					<WCButton
						className="two-factor__off"
						variant="tertiary"
						isDestructive
						size="compact"
						onClick={ () =>
							isSelf
								? confirmed( () => setQuestion( 'off' ) )
								: setQuestion( 'off' )
						}
					>
						{ __( 'Turn off two-factor authentication' ) }
					</WCButton>
				) }
			</div>
			{ next && (
				<ConfirmItIsYou
					onConfirmed={ () => {
						next();
						setNext( null );
					} }
					onClose={ () => setNext( null ) }
				/>
			) }
			{ question === 'codes' && (
				<ConfirmDialog
					title={ __( 'Create new recovery codes?' ) }
					text={ __(
						'The codes that you have saved before do not work anymore.'
					) }
					label={ __( 'Create new codes' ) }
					onClose={ () => setQuestion( null ) }
					onConfirm={ async () => {
						await change( async () => {
							setCodes( await createCodes() );
							setIsSettingUp( false );
							return {
								content: __( 'Here are your new codes.' ),
								isVisible: true,
							};
						}, __( 'The codes could not be created.' ) );
					} }
				/>
			) }
			{ question === 'off' && (
				<ConfirmDialog
					title={
						isSelf
							? __( 'Turn off two-factor authentication?' )
							: sprintf(
									/* translators: %s: Name of a user. */
									__(
										'Turn off two-factor authentication for %s?'
									),
									userName
								)
					}
					text={
						isSelf
							? __(
									'Your password is then enough to log in. The app and the recovery codes do not work anymore.'
								)
							: __(
									'Their password is then enough to log in. They get an email about it.'
								)
					}
					label={ __( 'Turn off' ) }
					isDestructive
					onClose={ () => setQuestion( null ) }
					onConfirm={ async () => {
						await change( async () => {
							await ( isSelf ? turnOff() : resetUser( userId ) );
							setIsSettingUp( false );
							setCodes( null );
							return {
								content: __(
									'Two-factor authentication is off.'
								),
								isVisible: true,
							};
						}, __( 'It could not be turned off.' ) );
					} }
				/>
			) }
		</AdminScreen>
	);
}
