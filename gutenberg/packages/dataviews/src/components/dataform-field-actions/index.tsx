import { speak } from '@wordpress/a11y';
import { Button as WCButton } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Stack } from '@wordpress/ui';
import type { FieldAction, NormalizedField } from '../../types';

/**
 * The buttons below the control of a field, which suggest or compute a value.
 *
 * @param props
 * @param props.data     The item.
 * @param props.field    The field.
 * @param props.onChange Receives the changes of the item.
 */
export default function DataFormFieldActions< Item >( {
	data,
	field,
	onChange,
}: {
	data: Item;
	field: NormalizedField< Item >;
	onChange: ( value: Record< string, any > ) => void;
} ) {
	const [ busyId, setBusyId ] = useState< string >();
	const [ error, setError ] = useState< string >();
	const actions = field.actions?.filter(
		( { isEligible } ) => ! isEligible || isEligible( data )
	);

	if ( ! actions?.length || field.isDisabled( { item: data, field } ) ) {
		return null;
	}

	async function run( { id, callback }: FieldAction< Item > ) {
		setBusyId( id );
		setError( undefined );
		try {
			const value = await callback( { item: data } );
			if ( value !== undefined ) {
				onChange( field.setValue( { item: data, value } ) );
				speak(
					sprintf(
						/* translators: %s: The name of a field, e.g. "Slug". */
						__( '%s updated.' ),
						field.label
					)
				);
			}
		} catch ( reason ) {
			setError(
				( reason as { message?: string } )?.message ||
					__( 'Something went wrong. Try again.' )
			);
		}
		setBusyId( undefined );
	}

	return (
		<Stack
			className="dataforms-field-actions"
			direction="column"
			align="flex-start"
			gap="xs"
		>
			<Stack direction="row" wrap="wrap" gap="xs">
				{ actions.map( ( action ) => (
					<WCButton
						key={ action.id }
						accessibleWhenDisabled
						// A disabled button would not look busy.
						disabled={ !! busyId && busyId !== action.id }
						icon={ action.icon }
						isBusy={ busyId === action.id }
						onClick={ () => ! busyId && run( action ) }
						size="small"
						variant="tertiary"
					>
						{ action.label }
					</WCButton>
				) ) }
			</Stack>
			{ error && (
				<div className="dataforms-field-actions__error" role="alert">
					{ error }
				</div>
			) }
		</Stack>
	);
}
