import { usePrevious } from '@wordpress/compose';
import { Button as WCButton } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { caution, Icon, key, mobile, shield } from '@wordpress/icons';
import { AdminScreen, useAdminScreen } from '@wordpress/routes-admin-app';
import { Badge } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { ConfirmItIsYou } from './confirm-it-is-you';
import {
	confirmApp,
	createCodes,
	resetUser,
	turnOff,
	turnOnWithPasskeys,
} from './functions';
import { Factor } from './factor';
import { getMessage } from './messages';
import { AddPasskey, OfferSecondStep, Passkeys } from './passkeys';
import { RecoveryCodes } from './recovery-codes';
import { SetupApp } from './setup-app';
import type { TwoFactorData } from './types';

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
		? __( 'For when you do not have your device. You have none yet.' )
		: __(
				'For when you do not have your device. You get them when you turn on two-factor authentication.'
			);

/**
 * Whether it is on, as the first thing that people see, and what they have to do.
 *
 * @param props
 * @param props.screen The data of the screen.
 */
function State( { screen }: { screen: TwoFactorData } ) {
	const { passkeys, recovery, isOn, isSelf, problem, since } = screen;
	const canUsePasskey = passkeys.some( ( { works } ) => works );
	let text: string;
	if ( ! isOn && isSelf && screen.isRequired ) {
		text = sprintf(
			/* translators: %s: Date. */
			__(
				'This site requires it for your role from %s on. Set it up before, or you do that the next time that you log in.'
			),
			screen.deadline
		);
	} else if ( ! isOn && canUsePasskey ) {
		text = __(
			'You can log in with a passkey. Your password alone still works too, so a stolen password is enough to get into your account.'
		);
	} else if ( ! isOn ) {
		text = isSelf
			? __(
					'A stolen password is enough to get into your account. With two-factor authentication, people also need your device or a code from your phone.'
				)
			: __(
					'They only need their password to log in. Only they can set it up, in their profile.'
				);
	} else if ( ! isSelf ) {
		text = sprintf(
			/* translators: %s: Date. */
			__( 'Since %s. They need more than their password to log in.' ),
			since
		);
	} else if ( problem === 'app' ) {
		text = __(
			'The codes of your app do not work anymore, because the security keys of this site have changed. Set the app up again. Until then, you need a recovery code or a code by email to log in.'
		);
	} else if ( problem === 'address' ) {
		text = __(
			'Your passkeys do not work at this address, because the domain of the site has changed. Add a new one. Until then, you need a recovery code or a code by email to log in.'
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
					'You have no recovery codes left. Without your device, you can not log in. Create new ones now.'
				);
	} else if ( passkeys.length ) {
		text = __(
			'You log in with a passkey, or with your password and a second step.'
		);
	} else {
		text = __(
			'After your password, WordPress asks for a code from your phone.'
		);
	}

	let className = 'two-factor__state';
	if ( problem ) {
		className += ' has-problem';
	} else if ( isOn ) {
		className += ' is-on';
	}
	return (
		<div className={ className }>
			<span className="two-factor__icon">
				<Icon icon={ problem ? caution : shield } />
			</span>
			<div>
				<h2>
					{ isOn
						? __( 'Two-factor authentication is on' )
						: __( 'Two-factor authentication is off' ) }
				</h2>
				<p>{ text }</p>
			</div>
		</div>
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
		passkeys,
		isOn,
		isRequired,
		canReset,
		recovery,
		problem: toDo,
		isSelf,
		isConfirmed,
		noCode,
		hasFactor,
		hasPasskey,
		userId,
		userName,
	} = screen;
	const admin = useAdminScreen( screen );
	const { change, isChanging } = admin;
	const [ isSettingUp, setIsSettingUp ] = useState( false );
	const [ isAdding, setIsAdding ] = useState( false );
	const [ isOffering, setIsOffering ] = useState( false );
	const turnOnButton = useRef< HTMLButtonElement >( null );
	const wasOffering = usePrevious( isOffering );
	useEffect( () => {
		// The dialog that opened it is gone, so nothing else gets the focus back.
		if ( wasOffering && ! isOffering ) {
			turnOnButton.current?.focus();
		}
	}, [ isOffering, wasOffering ] );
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

	const canUsePasskey = passkeys.some( ( { works } ) => works );
	const turnOn = () =>
		change( async () => {
			const newCodes = await turnOnWithPasskeys();
			setCodes( newCodes.length ? newCodes : null );
			return {
				content: __( 'Two-factor authentication is on.' ),
				isVisible: true,
			};
		}, __( 'It could not be turned on.' ) );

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
						isReplacing={ !! app }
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
						<Passkeys
							screen={ screen }
							change={ change }
							confirmed={ confirmed }
							isDisabled={ !! codes }
							onAdd={ () =>
								confirmed( () => setIsAdding( true ) )
							}
						/>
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
								variant={
									isOn || canUsePasskey || screen.canAdd
										? 'secondary'
										: 'primary'
								}
								size="compact"
								aria-expanded={ isSettingUp }
								disabled={ !! codes }
								accessibleWhenDisabled
								onClick={ () => confirmed( openSetup ) }
							>
								{ app ? __( 'Replace' ) : __( 'Set up' ) }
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
				{ canReset && (
					<div className="two-factor__reset">
						<h3>{ __( 'Have they lost their device?' ) }</h3>
						<p>
							{ __(
								'After a reset, they log in with only their password, and can set it up again. Their app, their passkeys and their recovery codes do not work anymore. They get an email about it.'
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
				{ isSelf && ! isOn && canUsePasskey && (
					<WCButton
						ref={ turnOnButton }
						className="two-factor__on"
						variant="primary"
						__next40pxDefaultSize
						disabled={ isChanging }
						accessibleWhenDisabled
						onClick={ () => confirmed( () => void turnOn() ) }
					>
						{ __( 'Turn on two-factor' ) }
					</WCButton>
				) }
				{ isSelf && isOn && ! isRequired && (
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
					canUsePassword={ screen.canUsePassword }
					hasPasskey={ hasPasskey }
					onConfirmed={ () => {
						next();
						setNext( null );
					} }
					onClose={ () => setNext( null ) }
				/>
			) }
			{ isAdding && (
				<AddPasskey
					screen={ screen }
					change={ change }
					onAdded={ () => {
						setIsAdding( false );
						if ( ! isOn && isRequired ) {
							void turnOn();
						} else {
							setIsOffering( ! isOn && ! canUsePasskey );
						}
					} }
					onClose={ () => setIsAdding( false ) }
				/>
			) }
			{ isOffering && (
				<OfferSecondStep
					onAccept={ () => {
						setIsOffering( false );
						void turnOn();
					} }
					onClose={ () => setIsOffering( false ) }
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
