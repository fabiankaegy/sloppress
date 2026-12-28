import { render } from 'vitest-browser-react';
import { page } from 'vitest/browser';
import { describe, expect, it } from 'vitest';
import '@wordpress/theme/design-tokens.css';
import { Switch } from '@wordpress/ui';
// The one of WordPress makes a disabled checkbox lighter.
import '../../../../src/wp-admin/css/forms.css';
import '../../admin-screen/style.css';

const PROPERTIES = [
	'width',
	'height',
	'backgroundColor',
	'borderTopColor',
	'borderTopWidth',
	'opacity',
] as const;

const read = ( element: Element, pseudo?: string ) => {
	const style = window.getComputedStyle( element, pseudo );
	return PROPERTIES.map( ( name ) => style[ name ] );
};

describe( 'A checkbox that is a switch', () => {
	it.each( [
		{ checked: false, disabled: false },
		{ checked: true, disabled: false },
		{ checked: false, disabled: true },
		{ checked: true, disabled: true },
	] )(
		'looks like the one of the components (on: $checked, disabled: $disabled)',
		async ( { checked, disabled } ) => {
			await render(
				<div className="admin-app">
					<Switch
						data-testid="component"
						defaultChecked={ checked }
						disabled={ disabled }
					/>
					<input
						data-testid="checkbox"
						type="checkbox"
						className="admin-app__toggle"
						style={ { appearance: 'none' } }
						defaultChecked={ checked }
						disabled={ disabled }
					/>
				</div>
			);
			const component = page.getByTestId( 'component' ).element();
			const checkbox = page.getByTestId( 'checkbox' ).element();
			const thumb = component.lastElementChild!;

			expect( read( checkbox, '::before' ) ).toEqual( read( thumb ) );
			expect( read( checkbox ).slice( 0, 2 ) ).toEqual(
				read( component ).slice( 0, 2 )
			);
			expect( getComputedStyle( checkbox ).borderTopColor ).toBe(
				getComputedStyle( component ).borderTopColor
			);
			// The checkbox moves its thumb without a new layout.
			const { insetInlineStart, translate } = getComputedStyle(
				checkbox,
				'::before'
			);
			expect(
				parseFloat( insetInlineStart ) +
					( parseFloat( translate ) || 0 )
			).toBe( parseFloat( getComputedStyle( thumb ).insetInlineStart ) );
		}
	);
} );
