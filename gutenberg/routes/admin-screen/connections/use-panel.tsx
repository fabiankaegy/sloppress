import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { plugins } from '@wordpress/icons';
import { AdminPanel } from '@wordpress/routes-admin-app';
import { SelectControl, Stack, Text } from '@wordpress/ui';
import { Chevron, Plain, Problem } from './parts';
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
 * Something that the site does and that has no service, with the next step.
 *
 * @param props
 * @param props.use      What it does.
 * @param props.services The services.
 * @param props.isOpen   Whether its panel is open.
 * @param props.onClick  Opens and closes the panel. Nothing when all that helps is already on the screen.
 */
export function UseRow( {
	use,
	services,
	isOpen,
	onClick,
}: {
	use: ServiceUse;
	services: Connector[];
	isOpen: boolean;
	onClick?: () => void;
} ) {
	const { label, description, needed, problem, chosen } = use;
	const content = (
		<>
			<Plain icon={ plugins } />
			<span className="admin-app__connections-name">
				<strong dir="auto">{ label }</strong>
			</span>
			<span className="admin-app__connections-cell">{ description }</span>
			<span className="admin-app__connections-cell">
				{ problem === 'none' && needed }
				{ problem === 'choose' && __( 'No service chosen yet' ) }
				{ problem === 'gone' && (
					<Problem>
						{ sprintf(
							/* translators: %s: Name of a service. */
							__( '%s is not connected anymore' ),
							services.find( ( { id } ) => id === chosen )
								?.name ?? chosen
						) }
					</Problem>
				) }
			</span>
			<span className="admin-app__connections-by" />
		</>
	);
	return (
		<li>
			{ onClick ? (
				<button
					type="button"
					className={ `admin-app__connections-row${
						isOpen ? ' is-current' : ''
					}` }
					aria-expanded={ isOpen }
					onClick={ onClick }
				>
					{ content }
					<Chevron />
				</button>
			) : (
				<div className="admin-app__connections-row is-fixed">
					{ content }
				</div>
			) }
		</li>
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
