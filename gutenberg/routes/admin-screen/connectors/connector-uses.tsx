import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { SelectControl, Stack, Text } from '@wordpress/ui';
import { getStateLabel } from './connector-card';
import type { Connector, ConnectorUse } from './types';

/**
 * What the site does with other services, and which one it has for each.
 *
 * @param props
 * @param props.uses       What it does.
 * @param props.connectors The services.
 * @param props.openName   The name of the use whose panel is open.
 * @param props.searchUrl  Where to find plugins for more services.
 * @param props.onOpen     Opens the panel of a use.
 */
export function ConnectorUses( {
	uses,
	connectors,
	openName,
	searchUrl,
	onOpen,
}: {
	uses: ConnectorUse[];
	connectors: Connector[];
	openName: string | null;
	searchUrl: string | null;
	onOpen: ( name: string ) => void;
} ) {
	const getName = ( id: string ) =>
		connectors.find( ( connector ) => connector.id === id )?.name ?? id;
	return (
		<ul className="admin-app__connector-uses">
			{ uses.map( ( use ) => {
				const { name, label, description, possible, problem } = use;
				const isOpen = name === openName;
				const service = connectors.find(
					( { id } ) => id === use.connector
				);
				// With one, there is nothing to choose.
				const canChoose =
					! use.asksPerson &&
					getConnected( use, connectors ).length >
						( problem === 'gone' ? 0 : 1 );
				return (
					<li
						key={ name }
						className={ isOpen ? 'is-current' : undefined }
					>
						<div>
							<Text render={ <h3 /> }>{ label }</Text>
							{ description && <p>{ description }</p> }
						</div>
						<div
							className={
								problem
									? 'admin-app__connector-missing'
									: undefined
							}
						>
							{ problem === '' && (
								<>
									{ service?.name }
									{ service && ! service.isConnected && (
										<span className="admin-app__connector-off">
											{ getStateLabel( service ) }
										</span>
									) }
								</>
							) }
							{ problem === '' &&
								use.asksPerson &&
								! service &&
								__( 'Chosen each time' ) }
							{ problem === 'choose' && __( 'Not chosen yet' ) }
							{ problem === 'gone' &&
								sprintf(
									/* translators: %s: Name of a service. */
									__( '%s is not connected anymore' ),
									getName( use.chosen )
								) }
							{ problem === 'none' && use.needed }
							{ problem === 'none' &&
								! possible.length &&
								searchUrl && (
									<>
										{ '. ' }
										<a href={ searchUrl }>
											{ __( 'Find a plugin' ) }
										</a>
									</>
								) }
						</div>
						{ canChoose && (
							<WCButton
								variant={
									problem === '' ? 'tertiary' : 'secondary'
								}
								size="compact"
								aria-expanded={ isOpen }
								aria-label={ sprintf(
									/* translators: %s: What the site does with a service. */
									__( 'Choose the service for “%s”' ),
									label
								) }
								onClick={ () => onOpen( name ) }
							>
								{ problem === ''
									? __( 'Change' )
									: __( 'Choose' ) }
							</WCButton>
						) }
					</li>
				);
			} ) }
		</ul>
	);
}

/**
 * Returns the services that a use can have now.
 *
 * @param use        The use.
 * @param connectors The services.
 */
const getConnected = ( use: ConnectorUse, connectors: Connector[] ) =>
	connectors.filter(
		( { id, service } ) =>
			use.possible.includes( id ) && service && service.state !== 'none'
	);

/**
 * The choice of the service for something that the site does.
 *
 * @param props
 * @param props.use        What it does.
 * @param props.connectors The services.
 * @param props.isBusy     Whether the server saves it.
 * @param props.onSave     Saves the choice.
 * @param props.onClose    Closes the panel.
 */
export function ConnectorUsePanel( {
	use,
	connectors,
	isBusy,
	onSave,
	onClose,
}: {
	use: ConnectorUse;
	connectors: Connector[];
	isBusy: boolean;
	onSave: ( id: string ) => void;
	onClose: () => void;
} ) {
	const [ id, setId ] = useState( use.connector ?? '' );
	const formId = 'admin-app-connector-use';
	const items = getConnected( use, connectors ).map( ( connector ) => ( {
		value: connector.id,
		label: connector.name,
	} ) );
	return (
		<AdminPanel
			title={ use.label }
			width="details"
			hasPadding
			isOpen
			canClose
			onClose={ onClose }
			footer={
				<WCButton
					variant="primary"
					type="submit"
					form={ formId }
					__next40pxDefaultSize
					isBusy={ isBusy }
					disabled={ ! id || id === use.connector || isBusy }
					accessibleWhenDisabled
				>
					{ __( 'Save' ) }
				</WCButton>
			}
		>
			<form
				id={ formId }
				onSubmit={ ( event ) => {
					event.preventDefault();
					onSave( id );
				} }
			>
				<Stack direction="column" gap="lg">
					{ use.description && <Text>{ use.description }</Text> }
					<SelectControl
						label={ __( 'Service' ) }
						items={ items }
						placeholder={ __( 'Choose a service' ) }
						value={
							items.find( ( { value } ) => value === id ) ?? null
						}
						onValueChange={ ( item ) => setId( item?.value ?? '' ) }
						disabled={ isBusy }
					/>
				</Stack>
			</form>
		</AdminPanel>
	);
}
