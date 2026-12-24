import { Modal, SearchControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import type { AvailableWidget } from './types';

/**
 * Asks which widget to add to an area.
 *
 * @param props
 * @param props.areaName  The name of the area.
 * @param props.available The widgets.
 * @param props.onAdd     Adds one.
 * @param props.onClose   Closes the dialog.
 */
export function AddWidgetDialog( {
	areaName,
	available,
	onAdd,
	onClose,
}: {
	areaName: string;
	available: AvailableWidget[];
	onAdd: ( widget: AvailableWidget ) => void;
	onClose: () => void;
} ) {
	const [ search, setSearch ] = useState( '' );
	const words = search.toLowerCase().split( /\s+/ );
	const found = available.filter( ( { name, description } ) =>
		words.every( ( word ) =>
			`${ name } ${ description }`.toLowerCase().includes( word )
		)
	);
	return (
		<Modal
			title={ sprintf(
				/* translators: %s: The name of a widget area. */
				__( 'Add a widget to %s' ),
				areaName
			) }
			size="medium"
			onRequestClose={ onClose }
			className="admin-app__widget-dialog"
		>
			<SearchControl
				label={ __( 'Search widgets' ) }
				placeholder={ __( 'Search widgets' ) }
				value={ search }
				onChange={ setSearch }
			/>
			{ found.length ? (
				<ul>
					{ found.map( ( widget ) => (
						<li key={ widget.id }>
							<button
								type="button"
								onClick={ () => onAdd( widget ) }
							>
								<strong>{ widget.name }</strong>
								<span>{ widget.description }</span>
							</button>
						</li>
					) ) }
				</ul>
			) : (
				<Text render={ <p /> } className="admin-app__hint">
					{ __( 'No widget has this in its name or description.' ) }
				</Text>
			) }
		</Modal>
	);
}
