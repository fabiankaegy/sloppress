import { Button as WCButton } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import {
	InputControl,
	InputLayout,
	Link,
	Notice,
	Stack,
	Text,
} from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { CopyButton } from '../copy-button';
import type { McpData } from './types';

/**
 * Whether apps may connect to this site, as the first card of the screen: all others are for what the site uses.
 *
 * @param props
 * @param props.mcp       Whether it is on.
 * @param props.isCurrent Whether its panel is open.
 * @param props.isBusy    Whether the server turns it on.
 * @param props.onTurnOn  Turns it on.
 * @param props.onOpen    Opens the panel.
 */
export function McpCard( {
	mcp,
	isCurrent,
	isBusy,
	onTurnOn,
	onOpen,
}: {
	mcp: McpData;
	isCurrent: boolean;
	isBusy: boolean;
	onTurnOn: () => void;
	onOpen: () => void;
} ) {
	const titleId = useId();
	return (
		<section
			className={ `admin-app__importer${ isCurrent ? ' is-current' : '' }` }
			aria-labelledby={ titleId }
		>
			<div className="admin-app__importer-header">
				<div className="admin-app__importer-title">
					<h2 id={ titleId }>{ __( 'Connected apps' ) }</h2>
					<p
						className={
							mcp.isOn ? 'admin-app__connector-on' : undefined
						}
					>
						{ mcp.isOn ? __( 'On' ) : __( 'Off' ) }
					</p>
				</div>
				{ mcp.isOn ? (
					<WCButton
						variant="secondary"
						size="compact"
						aria-label={ __( 'Manage connected apps' ) }
						aria-expanded={ isCurrent }
						onClick={ onOpen }
					>
						{ __( 'Manage' ) }
					</WCButton>
				) : (
					<WCButton
						variant="primary"
						size="compact"
						isBusy={ isBusy }
						disabled={ isBusy }
						accessibleWhenDisabled
						aria-label={ __( 'Turn on connected apps' ) }
						onClick={ onTurnOn }
					>
						{ __( 'Turn on' ) }
					</WCButton>
				) }
			</div>
			<p>
				{ __(
					'Everyone with an account here can let an app work on this site for them, such as an AI app that writes a draft. The app can only do what the person can do.'
				) }
			</p>
		</section>
	);
}

/**
 * Asks before old connections work again: someone can have stopped all apps because of one of them.
 *
 * @param props
 * @param props.mcp       How many there are, and where.
 * @param props.onConfirm Turns it on.
 * @param props.onClose   Closes the question.
 */
export function TurnOnQuestion( {
	mcp: { connections, appsUrl },
	onConfirm,
	onClose,
}: {
	mcp: McpData;
	onConfirm: () => Promise< void >;
	onClose: () => void;
} ) {
	return (
		<ConfirmDialog
			title={ __( 'Turn on connected apps?' ) }
			label={ __( 'Turn on' ) }
			text={ __(
				'If you do not know one of them, end it before you turn this on.'
			) }
			onConfirm={ onConfirm }
			onClose={ onClose }
		>
			<Text>
				{ sprintf(
					/* translators: %s: Number of connections. */
					_n(
						'%s connection from before works again immediately.',
						'%s connections from before work again immediately.',
						connections
					),
					connections.toLocaleString()
				) }{ ' ' }
				{ appsUrl && (
					<Link href={ appsUrl }>{ __( 'See connected apps' ) }</Link>
				) }
			</Text>
		</ConfirmDialog>
	);
}

/**
 * How an app gets to this site.
 *
 * @param props
 * @param props.mcp       The address, and the screens about it.
 * @param props.isBusy    Whether the server turns it off.
 * @param props.onTurnOff Turns it off.
 * @param props.onClose   Closes the panel.
 */
export function McpPanel( {
	mcp,
	isBusy,
	onTurnOff,
	onClose,
}: {
	mcp: McpData;
	isBusy: boolean;
	onTurnOff: () => void;
	onClose: () => void;
} ) {
	const { url, isSecure, hasLogin, links } = mcp;
	return (
		<AdminPanel
			title={ __( 'Connected apps' ) }
			width="details"
			hasPadding
			isOpen
			canClose
			takesFocus
			onClose={ onClose }
			footer={
				<WCButton
					variant="tertiary"
					isDestructive
					__next40pxDefaultSize
					isBusy={ isBusy }
					disabled={ isBusy }
					accessibleWhenDisabled
					onClick={ onTurnOff }
				>
					{ __( 'Turn off' ) }
				</WCButton>
			}
		>
			<Stack direction="column" gap="lg">
				{ ! isSecure && (
					<Notice.Root intent="warning">
						<Notice.Description>
							{ __(
								'This site has no HTTPS. Only apps on the same computer or network can reach it.'
							) }
						</Notice.Description>
					</Notice.Root>
				) }
				<InputControl
					label={ __( 'Address of this site for apps' ) }
					value={ url }
					readOnly
					onFocus={ ( event ) => event.currentTarget.select() }
					suffix={
						<InputLayout.Slot padding="minimal">
							<CopyButton
								className="admin-app__mcp-copy"
								label={ __( 'Copy address' ) }
								size="small"
								onCopy={ () =>
									navigator.clipboard.writeText( url )
								}
							/>
						</InputLayout.Slot>
					}
					// Someone opened the panel to copy it. On a phone, the button that opened it is gone.
					// eslint-disable-next-line jsx-a11y/no-autofocus
					autoFocus
				/>
				<p className="admin-app__mcp-help">
					{ hasLogin
						? __(
								'Add it in the app, where it is called a connector or an MCP server. The app then leads you here to log in and to choose what it may do.'
							)
						: __(
								'Add it in the app, where it is called a connector or an MCP server, with your username and an application password.'
							) }
				</p>
				{ links.length > 0 && (
					<ul className="admin-app__mcp-links">
						{ links.map( ( { label, href } ) => (
							<li key={ href }>
								<Link href={ href }>{ label }</Link>
							</li>
						) ) }
					</ul>
				) }
			</Stack>
		</AdminPanel>
	);
}
