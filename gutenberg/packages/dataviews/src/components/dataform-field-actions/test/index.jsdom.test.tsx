import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { speak } from '@wordpress/a11y';
import { useState } from '@wordpress/element';
import DataForm from '../../../dataform';
import type { Field, FieldAction } from '../../../types';

vi.mock( '@wordpress/a11y', () => ( { speak: vi.fn() } ) );

type Item = { excerpt: string };

function Form( {
	action,
	field,
}: {
	action: Partial< FieldAction< Item > >;
	field?: Partial< Field< Item > >;
} ) {
	const [ data, setData ] = useState( { excerpt: 'Old' } );
	return (
		<DataForm< Item >
			data={ data }
			fields={ [
				{
					id: 'excerpt',
					label: 'Excerpt',
					type: 'text',
					actions: [
						{
							id: 'suggest',
							label: 'Suggest',
							callback: () => undefined,
							...action,
						},
						{
							id: 'shorten',
							label: 'Shorten',
							callback: ( { item } ) =>
								item.excerpt.slice( 0, 1 ),
						},
					],
					...field,
				},
			] }
			form={ { fields: [ 'excerpt' ] } }
			onChange={ ( edits ) => setData( { ...data, ...edits } ) }
		/>
	);
}

describe( 'DataFormFieldActions', () => {
	it( 'sets the value that the action returns', async () => {
		const user = userEvent.setup();
		render( <Form action={ {} } /> );

		await user.click( screen.getByRole( 'button', { name: 'Shorten' } ) );

		expect( screen.getByRole( 'textbox' ) ).toHaveValue( 'O' );
		expect( speak ).toHaveBeenCalledExactlyOnceWith( 'Excerpt updated.' );
	} );

	it( 'keeps the value when the action returns nothing', async () => {
		const user = userEvent.setup();
		render( <Form action={ {} } /> );

		await user.click( screen.getByRole( 'button', { name: 'Suggest' } ) );

		expect( screen.getByRole( 'textbox' ) ).toHaveValue( 'Old' );
	} );

	it( 'runs one action at a time', async () => {
		const user = userEvent.setup();
		const { promise, resolve } = Promise.withResolvers< string >();
		const callback = vi.fn( () => promise );
		render( <Form action={ { callback } } /> );
		const suggest = screen.getByRole( 'button', { name: 'Suggest' } );
		const shorten = screen.getByRole( 'button', { name: 'Shorten' } );

		await user.dblClick( suggest );
		expect( callback ).toHaveBeenCalledOnce();
		expect( suggest ).toHaveFocus();
		expect( shorten ).toHaveAttribute( 'aria-disabled', 'true' );

		resolve( 'New' );
		expect( await screen.findByDisplayValue( 'New' ) ).toBeVisible();
		expect( shorten ).not.toHaveAttribute( 'aria-disabled' );
	} );

	it( 'shows the error of an action until it runs again', async () => {
		const user = userEvent.setup();
		const callback = vi
			.fn()
			.mockRejectedValueOnce( new Error( 'The service is down.' ) )
			.mockResolvedValueOnce( 'New' );
		render( <Form action={ { callback } } /> );
		const suggest = screen.getByRole( 'button', { name: 'Suggest' } );

		await user.click( suggest );
		expect( screen.getByRole( 'alert' ) ).toHaveTextContent(
			'The service is down.'
		);

		await user.click( suggest );
		expect( screen.queryByRole( 'alert' ) ).not.toBeInTheDocument();
		expect( screen.getByRole( 'textbox' ) ).toHaveValue( 'New' );
	} );

	it( 'shows only the eligible actions', () => {
		render( <Form action={ { isEligible: () => false } } /> );

		expect(
			screen.queryByRole( 'button', { name: 'Suggest' } )
		).not.toBeInTheDocument();
		expect(
			screen.getByRole( 'button', { name: 'Shorten' } )
		).toBeVisible();
	} );

	it( 'shows no actions for a disabled or read-only field', () => {
		const { rerender } = render(
			<Form action={ {} } field={ { isDisabled: true } } />
		);
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();

		rerender( <Form action={ {} } field={ { readOnly: true } } /> );
		expect( screen.queryByRole( 'button' ) ).not.toBeInTheDocument();
	} );
} );
