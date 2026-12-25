import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { caution, Icon, key, mobile, shield } from '@wordpress/icons';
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
	sendCode,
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

const getNoCodesText = ( isOn: boolean ) =>
	isOn
		? __( 'For when you do not have your phone. You have none yet.' )
		: __(
				'For when you do not have your phone. You get them when you set up the app.'
			);

/**
 * Whether it is on, as the first thing that people see, and what they have to do.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
function State( { screen }: { screen: TwoFactorData } ) {
	const { app, recovery, isSelf, problem } = screen;
	let text: string;
	if ( ! app ) {
		text = isSelf
			? __(
					'A stolen password is enough to get into your account. With two-factor authentication, WordPress also asks for a code from your phone.'
				)
			: __(
					'They only need their password to log in. Only they can set it up, in their profile.'
				);
	} else if ( ! isSelf ) {
		text = sprintf(
			/* translators: %s: Date. */
			__( 'Since %s. They need a code from their phone to log in.' ),
			app.created
		);
	} else if ( problem === 'app' ) {
		text = __(
			'The codes of your app do not work anymore, because the security keys of this site have changed. Set the app up again. Until then, you need a recovery code or a code by email to log in.'
		);
	} else if ( problem === 'codes' ) {
		text = recovery?.left
			? sprintf(
					/* translators: %d: Number of codes. */
					_n(
						'You have only %d recovery code left. Create new ones before you need them.',
						'You have only %d recovery codes left. Create new ones before you need them.',
						recovery.left
					),
					recovery.left
				)
			: __(
					'You have no recovery codes left. Without your phone, you can not log in. Create new ones now.'
				);
	} else {
		text = __(
			'After your password, WordPress asks for a code from your phone.'
		);
	}

	let className = 'two-factor__state';
	if ( problem ) {
		className += ' has-problem';
	} else if ( app ) {
		className += ' is-on';
	}
	return (
		<div className={ className }>
			<span className="two-factor__icon">
				<Icon icon={ problem ? caution : shield } />
			</span>
			<div>
				<h2>
					{ app
						? __( 'Two-factor authentication is on' )
						: __( 'Two-factor authentication is off' ) }
				</h2>
				<p>{ text }</p>
			</div>
		</div>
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
 * Asks for a code before someone changes something, when the last one is some time ago. Someone who
 * turns it on has none, and enters the password.
 *
 * @param props
 * @param props.noCode      What to do instead, when there is nothing to confirm it with.
 * @param props.hasFactor   Whether they have a second factor.
 * @param props.onConfirmed Goes on.
 * @param props.onClose     Closes the dialog.
 */
function ConfirmItIsYou( {
	noCode,
	hasFactor,
	onConfirmed,
	onClose,
}: {
	noCode: TwoFactorData[ 'noCode' ];
	hasFactor: boolean;
	onConfirmed: () => void;
	onClose: () => void;
} ) {
	const [ code, setCode ] = useState( '' );
	const [ problem, setProblem ] = useState< string >();
	const [ isBusy, setIsBusy ] = useState( false );
	const [ way, setWay ] = useState< 'password' | 'email' >( 'password' );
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
						await confirmSession( code, way );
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
								: __( 'Send a code by email instead' ) }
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

/**
 * Two-factor authentication of a user: what is set up, and next to that what someone sets up.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
export function TwoFactorScreen( { screen }: { screen: TwoFactorData } ) {
	const {
		app,
		recovery,
		problem: toDo,
		isSelf,
		isConfirmed,
		noCode,
		hasFactor,
		userId,
		userName,
	} = screen;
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
				<State screen={ screen } />
				{ isSelf && (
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
									: getNoCodesText( isOn )
							}
						>
							{ isOn && (
								<WCButton
									variant={
										toDo === 'codes'
											? 'primary'
											: 'secondary'
									}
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
				{ ! isSelf && isOn && (
					<div className="two-factor__reset">
						<h3>{ __( 'Have they lost their phone?' ) }</h3>
						<p>
							{ __(
								'After a reset, they log in with only their password, and can set it up again. Their app and their recovery codes do not work anymore. They get an email about it.'
							) }
						</p>
						<WCButton
							variant="secondary"
							isDestructive
							__next40pxDefaultSize
							onClick={ () =>
								confirmed( () => setQuestion( 'off' ) )
							}
						>
							{ __( 'Reset' ) }
						</WCButton>
					</div>
				) }
				{ isSelf && isOn && (
					<WCButton
						className="two-factor__off"
						variant="tertiary"
						isDestructive
						size="compact"
						onClick={ () =>
							confirmed( () => setQuestion( 'off' ) )
						}
					>
						{ __( 'Turn off two-factor authentication' ) }
					</WCButton>
				) }
			</div>
			{ next && (
				<ConfirmItIsYou
					noCode={ noCode }
					hasFactor={ hasFactor }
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
										'Reset two-factor authentication for %s?'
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
					label={ isSelf ? __( 'Turn off' ) : __( 'Reset' ) }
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
