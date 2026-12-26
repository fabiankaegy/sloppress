import { Button as WCButton } from '@wordpress/components';
import { useId } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { Link, Stack, Text } from '@wordpress/ui';
import { ConfirmDialog } from '../confirm-dialog';
import { ConnectApp } from '../connect-app/connect-app';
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
					'Apps that use this site, such as an AI app that writes a draft. Everyone connects their own, and an app can only do what the person can do.'
				) }
				{ mcp.isOn && mcp.appsUrl && (
					<>
						{ ' ' }
						<Link href={ mcp.appsUrl }>
							{ __( 'See connected apps' ) }
						</Link>
					</>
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
 * @param props.mcp       The steps, and the screens about it.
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
	const { guide, links } = mcp;
	return (
		<AdminPanel
			title={ __( 'Manage connected apps' ) }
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
				{ guide && <ConnectApp guide={ guide } /> }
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
