import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from '@wordpress/element';
import DataForm from '../../../dataform';

function Form( { initialValue }: { initialValue?: string } ) {
	const [ data, setData ] = useState( { format: initialValue } );
	return (
		<DataForm
			data={ data }
			fields={ [
				{
					id: 'format',
					label: 'Format',
					type: 'text',
					elements: [
						{ value: 'venue', label: 'At a venue' },
						{ value: 'online', label: 'Online' },
					],
				},
			] }
			form={ { fields: [ 'format' ] } }
			onChange={ ( edits ) => setData( { ...data, ...edits } ) }
		/>
	);
}

describe( 'Select', () => {
	it( 'does not show an option that nobody chose', async () => {
		const user = userEvent.setup();
		render( <Form /> );
		const select = screen.getByRole( 'combobox', { name: 'Format' } );
		expect( select ).toHaveDisplayValue( 'Select' );

		await user.selectOptions( select, 'At a venue' );
		expect( select ).toHaveDisplayValue( 'At a venue' );
		expect( screen.getAllByRole( 'option' ) ).toHaveLength( 2 );
	} );

	it( 'shows a value that is not an option anymore', () => {
		render( <Form initialValue="cinema" /> );
		expect(
			screen.getByRole( 'combobox', { name: 'Format' } )
		).toHaveDisplayValue( 'cinema' );
	} );
} );
