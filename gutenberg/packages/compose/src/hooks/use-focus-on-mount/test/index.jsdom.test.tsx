import { render, screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { useFocusOnMount } from '..';

function Dialog( { children }: { children: React.ReactNode } ) {
	return (
		<div ref={ useFocusOnMount( 'firstInputElement' ) }>{ children }</div>
	);
}

describe( 'useFocusOnMount', () => {
	it( 'skips inputs in closed sections', async () => {
		render(
			<Dialog>
				<button>Open the section</button>
				<div hidden>
					<input aria-label="In the section" />
				</div>
				<input aria-label="Visible" />
			</Dialog>
		);
		await waitFor( () =>
			expect(
				screen.getByRole( 'textbox', { name: 'Visible' } )
			).toHaveFocus()
		);
	} );
} );
