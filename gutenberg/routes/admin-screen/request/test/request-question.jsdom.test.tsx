import { act, fireEvent, render, screen } from '@testing-library/react';
import { expect, test, vi } from 'vitest';
import { RequestQuestion } from '../request-question';

/** Lets the answer arrive. */
const settle = () => act( () => Promise.resolve() );

const getItems = ( count: number ) =>
	Array.from( { length: count }, ( _, index ) => ( {
		id: String( index ),
		message: `Change “Post ${ index }”?`,
	} ) );

test( 'a person can leave out some of several things', async () => {
	const onAnswer = vi.fn( async () => {} );
	render(
		<RequestQuestion
			question={ {
				message: 'x',
				button: 'Change',
				items: getItems( 3 ),
			} }
			onAnswer={ onAnswer }
		/>
	);
	fireEvent.click( screen.getAllByRole( 'checkbox' )[ 1 ] );
	await settle();
	fireEvent.click( screen.getByRole( 'button', { name: 'Change (2)' } ) );
	await settle();
	expect( onAnswer ).toHaveBeenCalledWith( {
		action: 'accept',
		content: { items: [ '0', '2' ] },
	} );
} );

test( 'nobody agrees to a line that does not show', async () => {
	const onAnswer = vi.fn( async () => {} );
	render(
		<RequestQuestion
			question={ {
				message: 'x',
				button: 'Change',
				items: getItems( 25 ),
			} }
			onAnswer={ onAnswer }
		/>
	);
	expect( screen.getAllByRole( 'checkbox' ) ).toHaveLength( 20 );
	const button = screen.getByRole( 'button', { name: 'Change (25)' } );
	fireEvent.click( button );
	await settle();
	expect( onAnswer ).not.toHaveBeenCalled();

	fireEvent.click( screen.getByRole( 'button', { name: 'Show all 25' } ) );
	await settle();
	expect( screen.getAllByRole( 'checkbox' ) ).toHaveLength( 25 );
	fireEvent.click( button );
	await settle();
	expect( onAnswer ).toHaveBeenCalledTimes( 1 );
} );

test( 'a fact needs an answer first', async () => {
	const onAnswer = vi.fn( async () => {} );
	render(
		<RequestQuestion
			question={ {
				message: 'When?',
				button: 'Answer',
				fields: { answer: { type: 'string', examples: [ 'At 10' ] } },
				required: [ 'answer' ],
			} }
			onAnswer={ onAnswer }
		/>
	);
	const button = screen.getByRole( 'button', { name: 'Answer' } );
	fireEvent.click( button );
	await settle();
	expect( onAnswer ).not.toHaveBeenCalled();
	fireEvent.click( screen.getByRole( 'button', { name: 'At 10' } ) );
	await settle();
	fireEvent.click( button );
	await settle();
	expect( onAnswer ).toHaveBeenCalledWith( {
		action: 'accept',
		content: { answer: 'At 10' },
	} );
} );

test( 'a single question shows what is different below it', () => {
	render(
		<RequestQuestion
			question={ {
				message:
					'Add “mara” as Editor? Email address: mara@example.org',
				asker: 'The app “Notebook” asks:',
				button: 'Add user',
				parts: {
					heading: 'Add “mara” as Editor?',
					item: 'mara',
					changes: [
						{
							label: 'Email address',
							from: '',
							to: 'mara@example.org',
						},
					],
					notes: 'Editors can publish.',
				},
			} }
			onAnswer={ async () => {} }
		/>
	);
	expect( screen.getByText( 'The app “Notebook” asks:' ) ).toBeVisible();
	expect( screen.getByText( 'Add “mara” as Editor?' ) ).toBeVisible();
	expect( screen.getByText( 'mara@example.org' ) ).toBeVisible();
	expect( screen.getByText( 'Editors can publish.' ) ).toBeVisible();
} );
