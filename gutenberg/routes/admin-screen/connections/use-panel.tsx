import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { SelectControl, Stack, Text } from '@wordpress/ui';
import { Problem } from './parts';
import type { Connector, ServiceUse } from './types';

/**
 * Returns the services that a use can have now.
 *
 * @param use      The use.
 * @param services The services.
 */
export const getPossible = ( use: ServiceUse, services: Connector[] ) =>
	services.filter(
		( { id, service } ) =>
			use.possible.includes( id ) && service && service.state !== 'none'
	);

/**
 * Something that the site does and that has no service, as a quiet line with the next step. It is no service, so it is not
 * in the list of these.
 *
 * @param props
 * @param props.use      What it does.
 * @param props.services The services.
 * @param props.canAdd   Whether "Add a service" is a panel. Otherwise, the services to add are on the screen.
 * @param props.openId   What is open next to the list.
 * @param props.onToggle Opens and closes a panel.
 */
export function UseLine( {
	use,
	services,
	canAdd,
	openId,
	onToggle,
}: {
	use: ServiceUse;
	services: Connector[];
	canAdd: boolean;
	openId: string;
	onToggle: ( id: string ) => void;
} ) {
	const { name, label, needed, problem, chosen } = use;
	const canChoose = getPossible( use, services ).length > 0;
	const panel = canChoose ? `use:${ name }` : 'services';
	let state: string = needed;
	if ( problem === 'choose' ) {
		state = __( 'No service chosen yet' );
	} else if ( problem === 'gone' ) {
		state = sprintf(
			/* translators: %s: Name of a service. */
			__( '%s is not connected anymore' ),
			services.find( ( { id } ) => id === chosen )?.name ?? chosen
		);
	}
	const text = sprintf(
		/* translators: 1: What the site does with a service. 2: Its state, such as "No service chosen yet". */
		__( '%1$s: %2$s' ),
		label,
		state
	);
	return (
		<p className="admin-app__connections-most">
			{ problem === 'gone' ? <Problem>{ text }</Problem> : text }{ ' ' }
			{ ( canChoose || canAdd ) && (
				<WCButton
					variant="link"
					aria-expanded={ openId === panel }
					aria-label={
						canChoose
							? sprintf(
									/* translators: %s: What the site does with a service. */
									__( 'Choose the service for “%s”' ),
									label
								)
							: sprintf(
									/* translators: %s: What the site does with a service. */
									__( 'Add a service for “%s”' ),
									label
								)
					}
					onClick={ () => onToggle( panel ) }
				>
					{ canChoose ? __( 'Choose' ) : __( 'Add a service' ) }
				</WCButton>
			) }
		</p>
	);
}

/**
 * The choice of the service for something that the site does.
 *
 * @param props
 * @param props.use      What it does.
 * @param props.services The services.
 * @param props.isBusy   Whether the server saves it.
 * @param props.onSave   Saves the choice.
 * @param props.onClose  Closes the panel.
 */
export function UsePanel( {
	use,
	services,
	isBusy,
	onSave,
	onClose,
}: {
	use: ServiceUse;
	services: Connector[];
	isBusy: boolean;
	onSave: ( id: string ) => void;
	onClose: () => void;
} ) {
	const [ id, setId ] = useState( use.connector ?? '' );
	const formId = 'admin-app-service-use';
	const items = getPossible( use, services ).map( ( item ) => ( {
		value: item.id,
		label: item.name,
	} ) );
	return (
		<AdminPanel
			title={ use.label }
			width="details"
			hasPadding
			isOpen
			canClose
			takesFocus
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
