import { createRoot } from '@wordpress/element';
import { expect, it, vi } from 'vitest';
import { page, userEvent } from 'vitest/browser';
import { Question } from '../question';

/**
 * Asks about ten things.
 *
 * @param onAnswer Gets the answer.
 */
function renderQuestion( onAnswer: ( answer: unknown ) => void ) {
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
	return root;
}

// Only a real browser sends a form with a key.
it( 'does not agree when somebody holds Enter on "Show all"', async () => {
	const onAnswer = vi.fn();
	const root = renderQuestion( onAnswer );
	const button = page.getByRole( 'button', { name: 'Show all 10' } );
	await expect.element( button ).toBeVisible();
	( button.element() as HTMLElement ).focus();
	await userEvent.keyboard( '{Enter>6/}' );
	await expect.element( page.getByRole( 'checkbox' ).nth( 8 ) ).toHaveFocus();
	await userEvent.keyboard( '{Enter}' );
	expect( onAnswer ).not.toHaveBeenCalled();

	// Neither does a click right after that, or a key that somebody has held since before.
	const agree = page.getByRole( 'button', { name: 'Publish (10)' } );
	( agree.element() as HTMLElement ).click();
	expect( onAnswer ).not.toHaveBeenCalled();
	await new Promise( ( done ) => setTimeout( done, 600 ) );
	// A screen reader clicks without a pointer or a key.
	( agree.element() as HTMLElement ).click();
	expect( onAnswer ).toHaveBeenCalledOnce();
	root.unmount();
} );

it( 'only takes a key that somebody has pressed after everything showed', async () => {
	const onAnswer = vi.fn();
	const root = renderQuestion( onAnswer );
	const showAll = page.getByRole( 'button', { name: 'Show all 10' } );
	await expect.element( showAll ).toBeVisible();
	const agree = page
		.getByRole( 'button', { name: 'Publish (10)' } )
		.element() as HTMLElement;
	agree.focus();
	// The space bar clicks when it comes up again.
	await userEvent.keyboard( '{ >}' );
	( showAll.element() as HTMLElement ).click();
	await new Promise( ( done ) => setTimeout( done, 600 ) );
	agree.focus();
	await userEvent.keyboard( '{/ }' );
	agree.focus();
	expect( onAnswer ).not.toHaveBeenCalled();

	await userEvent.keyboard( '{ }' );
	expect( onAnswer ).toHaveBeenCalledOnce();
	root.unmount();
} );
