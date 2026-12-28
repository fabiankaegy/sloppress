import { readFileSync } from 'node:fs';
import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import {
	ChangeBar,
	ChangedText,
	ChangeProgress,
	ChangeQuestion,
	ChangeRow,
	getPlainText,
	type ChangedPart,
} from '..';

const PARTS: ChangedPart[] = [
	{ type: 'same', text: 'It costs ' },
	{ type: 'old', text: '€28' },
	{ type: 'new', text: '<b>€32</b>' },
	{ type: 'same', text: '.' },
];

describe( 'ChangedText', () => {
	it( 'has the old and the new words, as text', () => {
		render( <ChangedText parts={ PARTS } /> );
		expect( screen.getByRole( 'deletion' ) ).toHaveTextContent(
			'Deleted: €28'
		);
		// Not as an element.
		expect( screen.getByRole( 'insertion' ) ).toHaveTextContent(
			'Added: <b>€32</b>'
		);
	} );

	it( 'shows signs that nobody sees, and keeps the joiners of a language', () => {
		render(
			<ChangedText
				parts={ [
					{
						type: 'old',
						text: 'می\u200cخواهم 👩\u200d🎨 1\ufe0f\u20e3',
					},
					{
						type: 'new',
						text: 'pay.ex\u200bam\u200dple \u202eab\u00adc\ufe0f',
					},
				] }
			/>
		);
		expect( screen.getByRole( 'deletion' ) ).toHaveTextContent(
			/می‌خواهم 👩‍🎨 1\ufe0f\u20e3/
		);
		expect( screen.getByRole( 'insertion' ) ).toHaveTextContent(
			/pay\.ex\[U\+200B\]am\[U\+200D\]ple \[U\+202E\]ab\[U\+00AD\]c\[U\+FE0F\]/
		);
	} );

	it( 'reads as before or after the change', () => {
		expect( getPlainText( PARTS, 'before' ) ).toBe( 'It costs €28.' );
		expect( getPlainText( PARTS ) ).toBe( 'It costs <b>€32</b>.' );
	} );

	it( 'has the red and the green of the revisions', () => {
		const read = ( path: string ) =>
			readFileSync( new URL( path, import.meta.url ), 'utf8' );
		const colors = ( css: string ) =>
			new Set(
				css.match(
					/background-color: color-mix\(in srgb, currentColor 5%, #\w{6} 15%\)/g
				)
			);
		expect( colors( read( '../style.module.css' ) ) ).toEqual(
			colors(
				read(
					'../../../../editor/src/components/post-revisions-preview/revisions-canvas.tsx'
				)
			)
		);
	} );
} );

describe( 'ChangeRow', () => {
	it( 'opens with its title, and an action does not open it', () => {
		const onOpen = vi.fn();
		const onUndo = vi.fn();
		render(
			<ChangeRow
				title="Contact"
				state="Suggested"
				from="Front desk"
				time="Just now"
				isCurrent
				onOpen={ onOpen }
				actions={ <button onClick={ onUndo }>Undo</button> }
			/>
		);
		fireEvent.click( screen.getByRole( 'button', { name: 'Undo' } ) );
		expect( onUndo ).toHaveBeenCalled();
		expect( onOpen ).not.toHaveBeenCalled();
		const title = screen.getByRole( 'button', { name: 'Contact' } );
		expect( title ).toHaveAttribute( 'aria-current', 'true' );
		fireEvent.click( title );
		expect( onOpen ).toHaveBeenCalledOnce();
	} );
} );

describe( 'ChangeRow with a note', () => {
	it( 'does not cut it', () => {
		render( <ChangeRow title="Contact" note="The page has changed" /> );
		expect( screen.getByText( 'The page has changed' ) ).toBeVisible();
	} );
} );

describe( 'ChangeRow in a text', () => {
	it( 'has its state next to what kind of change it is', () => {
		render(
			<ChangeRow
				title="Contact"
				state="Suggested"
				what="New price"
				isInText
			/>
		);
		expect( screen.getByRole( 'article' ) ).toHaveTextContent(
			'ContactSuggestedNew price'
		);
	} );
} );

describe( 'ChangeBar', () => {
	it( 'is a group with the decision', () => {
		render(
			<ChangeBar title="New hours" details="Suggested">
				<button>Publish</button>
			</ChangeBar>
		);
		expect(
			screen.getByRole( 'group', { name: 'What to do with this change' } )
		).toContainElement( screen.getByRole( 'button', { name: 'Publish' } ) );
	} );
} );

describe( 'ChangeQuestion', () => {
	it( 'has a button for each answer, and one for later', () => {
		const onAnswer = vi.fn();
		const onLater = vi.fn();
		render(
			<ChangeQuestion
				question="Which one is right?"
				answers={ [ '€28', '€32' ] }
				onAnswer={ onAnswer }
				onLater={ onLater }
			/>
		);
		expect(
			screen.getByRole( 'group', { name: 'Which one is right?' } )
		).toBeVisible();
		fireEvent.click( screen.getByRole( 'button', { name: '€32' } ) );
		expect( onAnswer ).toHaveBeenCalledWith( '€32' );
		fireEvent.click(
			screen.getByRole( 'button', { name: 'I don’t know yet' } )
		);
		expect( onLater ).toHaveBeenCalled();
	} );

	it( 'can offer an answer in own words', () => {
		render(
			<ChangeQuestion
				question="Which one is right?"
				answers={ [ '€28' ] }
				onAnswer={ () => {} }
				onLater={ () => {} }
				laterLabel="Something else…"
			/>
		);
		expect(
			screen.getAllByRole( 'button' ).map( ( b ) => b.textContent )
		).toEqual( [ '€28', 'Something else…' ] );
	} );
} );

describe( 'ChangeProgress', () => {
	it( 'says how far it is', () => {
		const { rerender } = render(
			<ChangeProgress
				label="Shorter texts"
				done={ 3 }
				total={ 12 }
				details="About a minute left"
			/>
		);
		const bar = screen.getByRole( 'progressbar', {
			name: 'Shorter texts',
		} );
		expect( bar ).toHaveAttribute( 'aria-valuetext', '3 of 12' );
		expect(
			screen.getByText( '3 of 12 · About a minute left' )
		).toBeVisible();
		rerender(
			<ChangeProgress label="Shorter texts" done={ 0 } total={ null } />
		);
		expect( bar ).not.toHaveAttribute( 'aria-valuenow' );
	} );
} );
