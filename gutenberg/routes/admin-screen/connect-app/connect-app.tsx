import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import {
	useCallback,
	useEffect,
	useId,
	useRef,
	useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Link, Notice, Spinner, Text } from '@wordpress/ui';
import { CopyButton } from '../copy-button';
import type {
	AppToConnect,
	ConnectAppData,
	ConnectStep,
	NewConnection,
} from './types';
import { useNewConnection } from './use-new-connection';

/** The setting of the user with the app that they have chosen last. WordPress takes dashes out of its value. */
const SETTING = 'connect_app';

const remember = ( id: string ) =>
	(
		window as unknown as {
			setUserSetting?: ( name: string, value: string ) => void;
		}
	 ).setUserSetting?.( SETTING, id.replaceAll( '-', '_' ) );

/** The rest of the page is a link. A button of an app opens another program, or a new tab. */
const isScreen = ( url: string ) => url.startsWith( window.location.origin );

const getProblem = ( { name, problem }: AppToConnect ) => {
	switch ( problem ) {
		case 'local':
			return sprintf(
				/* translators: %s: Name of an app. */
				__(
					'%s runs on the internet, and this site is only on your computer or in your network. It works as soon as the site has a public address with HTTPS.'
				),
				name
			);
		case 'insecure':
			return sprintf(
				/* translators: %s: Name of an app. */
				__(
					'%s only connects to sites with HTTPS. Ask your host to turn it on.'
				),
				name
			);
		default:
			return sprintf(
				/* translators: %s: Name of an app. */
				__(
					'%s only connects to sites without a port in their address.'
				),
				name
			);
	}
};

function Step( {
	step: { text, link, code },
	isMain,
	onUse,
}: {
	step: ConnectStep;
	isMain: boolean;
	onUse: () => void;
} ) {
	return (
		<li className="admin-app__connect-step">
			{ link && ! isScreen( link.url ) && (
				<WCButton
					variant={ isMain ? 'primary' : 'secondary' }
					__next40pxDefaultSize
					href={ link.url }
					target={
						link.url.startsWith( 'http' ) ? '_blank' : undefined
					}
					rel="noreferrer"
					onClick={ onUse }
				>
					{ link.label }
				</WCButton>
			) }
			<p>
				{ text }
				{ link && isScreen( link.url ) && (
					<>
						{ ' ' }
						<Link href={ link.url }>{ link.label }</Link>
					</>
				) }
			</p>
			{ code && (
				<div className="admin-app__connect-code">
					{ /* With the keyboard, someone can scroll and select it. */ }
					<pre
						tabIndex={ 0 }
						role="group"
						aria-label={ __( 'Text to copy' ) }
					>
						{ code }
					</pre>
					<CopyButton
						hasText
						label={ __( 'Copy' ) }
						onCopy={ async () => {
							await navigator.clipboard.writeText( code );
							onUse();
						} }
					/>
				</div>
			) }
		</li>
	);
}

function Connected( {
	connection: { name, allowed },
	idea,
	children,
}: {
	connection: NewConnection;
	idea: string;
	children?: React.ReactNode;
} ) {
	const ref = useRef< HTMLHeadingElement >( null );
	// What had the focus is gone.
	useEffect( () => ref.current?.focus(), [] );
	return (
		<div className="admin-app__connect-done">
			<h3 ref={ ref } tabIndex={ -1 }>
				{ sprintf(
					/* translators: %s: Name of an app. */
					__( '%s is connected' ),
					name
				) }
			</h3>
			<p>
				{ __( 'It can do this for you, and never more than you can:' ) }
			</p>
			<ul>
				{ allowed.map( ( label ) => (
					<li key={ label }>{ label }</li>
				) ) }
			</ul>
			{ idea && (
				<>
					<p>{ __( 'Ask it something first, such as:' ) }</p>
					<div className="admin-app__connect-code">
						<p>{ idea }</p>
						<CopyButton
							hasText
							label={ __( 'Copy' ) }
							onCopy={ () =>
								navigator.clipboard.writeText( idea )
							}
						/>
					</div>
				</>
			) }
			{ children && (
				<div className="admin-app__connect-next">{ children }</div>
			) }
		</div>
	);
}

/**
 * How to connect an app with this site, for the apps that most people have. It notices when that worked.
 *
 * @param props
 * @param props.guide       The apps and their steps.
 * @param props.intro       What is above the apps, until one is connected.
 * @param props.isInPanel   Whether someone has just opened it. The focus then goes to the apps.
 * @param props.onConnected Called when an app is connected.
 * @param props.children    What comes after that, such as a button to the list.
 */
export function ConnectApp( {
	guide,
	intro,
	isInPanel = false,
	onConnected,
	children,
}: {
	guide: ConnectAppData;
	intro?: React.ReactNode;
	isInPanel?: boolean;
	onConnected?: () => void;
	children?: React.ReactNode;
} ) {
	const { apps, idea } = guide;
	const id = useId();
	const [ current, setCurrent ] = useState( guide.current );
	// The app whose text someone has copied, or whose button they have used.
	const [ waitsFor, setWaitsFor ] = useState< AppToConnect | null >( null );
	const [ isLate, setIsLate ] = useState( false );
	// A new version of the screen knows the new connection already.
	const [ lastId ] = useState( guide.lastId );
	const connection = useNewConnection(
		lastId,
		!! waitsFor && ! isLate,
		useCallback( () => setIsLate( true ), [] )
	);

	const currentRef = useRef< HTMLInputElement >( null );
	useEffect( () => {
		if ( isInPanel ) {
			currentRef.current?.focus();
		}
	}, [ isInPanel ] );

	const isConnected = !! connection;
	const onConnectedRef = useRef( onConnected );
	useEffect( () => {
		onConnectedRef.current = onConnected;
	} );
	useEffect( () => {
		if ( isConnected ) {
			onConnectedRef.current?.();
		}
	}, [ isConnected ] );

	if ( connection ) {
		return (
			<Connected connection={ connection } idea={ idea }>
				{ children }
			</Connected>
		);
	}

	const wait = ( app: AppToConnect ) => {
		setWaitsFor( app );
		setIsLate( false );
		speak(
			sprintf(
				/* translators: %s: Name of an app. */
				__( 'Waiting for %s…' ),
				app.name
			)
		);
	};

	const state = (
		<div className="admin-app__connect-state">
			{ waitsFor && ! isLate && (
				<>
					<Spinner />
					{ sprintf(
						/* translators: %s: Name of an app. */
						__( 'Waiting for %s…' ),
						waitsFor.name
					) }
				</>
			) }
			{ waitsFor && isLate && (
				<>
					{ sprintf(
						/* translators: %s: Name of an app. */
						__( '%s is not connected yet.' ),
						waitsFor.name
					) }
					<WCButton variant="link" onClick={ () => wait( waitsFor ) }>
						{ __( 'Wait again' ) }
					</WCButton>
				</>
			) }
		</div>
	);

	return (
		<div className="admin-app__connect">
			{ intro }
			<div className="admin-app__connect-columns">
				<fieldset className="admin-app__connect-apps">
					<legend>{ __( 'Your app' ) }</legend>
					{ apps.map( ( { id: appId, name, about, problem } ) => (
						<label key={ appId } htmlFor={ `${ id }-${ appId }` }>
							<input
								ref={ appId === current ? currentRef : null }
								type="radio"
								id={ `${ id }-${ appId }` }
								name={ id }
								checked={ appId === current }
								onChange={ () => {
									setCurrent( appId );
									remember( appId );
								} }
							/>
							<span>{ name }</span>{ ' ' }
							{ ( problem || about ) && (
								<small>
									{ problem
										? __( 'Can’t reach this site' )
										: about }
								</small>
							) }
						</label>
					) ) }
				</fieldset>
				{ /* All are there, on top of each other, so that nothing moves when someone chooses another one. */ }
				<div className="admin-app__connect-steps">
					{ apps.map( ( app ) => (
						<section
							key={ app.id }
							aria-label={ app.name }
							className={
								app.id === current ? 'is-current' : undefined
							}
						>
							{ app.problem ? (
								<Notice.Root intent="warning">
									<Notice.Description>
										{ getProblem( app ) }
									</Notice.Description>
								</Notice.Root>
							) : (
								<>
									<ol>
										{ app.steps.map( ( step, index ) => (
											<Step
												key={ step.text }
												step={ step }
												isMain={ index === 0 }
												onUse={ () => wait( app ) }
											/>
										) ) }
									</ol>
									{ app.note && (
										<Text
											className="admin-app__connect-note"
											render={ <p /> }
										>
											{ app.note }
										</Text>
									) }
									{ app.id === current ? (
										state
									) : (
										<div className="admin-app__connect-state" />
									) }
								</>
							) }
						</section>
					) ) }
				</div>
			</div>
		</div>
	);
}
