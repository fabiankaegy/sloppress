import { createRoot } from '@wordpress/element';
import { expect, it, vi } from 'vitest';
import { page, userEvent } from 'vitest/browser';
import { Question } from '../question';

// Only a real browser sends a form with a key.
it( 'does not agree when somebody holds Enter on "Show all"', async () => {
	const onAnswer = vi.fn();
	const items = Array.from( { length: 10 }, ( _, index ) => ( {
		id: `i-${ index }`,
		message: `Publish number ${ index }?`,
	} ) );
	const root = createRoot(
		document.body.appendChild( document.createElement( 'div' ) )
	);
	root.render(
		<Question
			item={
				{
					type: 'question',
					id: 'q',
					question: {
						message: 'Publish these?',
						button: 'Publish',
						items,
					},
					answer: null,
					at: null,
				} as any
			}
			isOver={ false }
			onAnswer={ onAnswer }
		/>
	);
	const button = page.getByRole( 'button', { name: 'Show all 10' } );
	await expect.element( button ).toBeVisible();
	( button.element() as HTMLElement ).focus();
	await userEvent.keyboard( '{Enter>6/}' );
	await expect.element( page.getByRole( 'checkbox' ).nth( 8 ) ).toHaveFocus();
	await userEvent.keyboard( '{Enter}' );
	expect( onAnswer ).not.toHaveBeenCalled();

	await page.getByRole( 'button', { name: 'Publish (10)' } ).click();
	expect( onAnswer ).toHaveBeenCalledOnce();
	root.unmount();
} );
