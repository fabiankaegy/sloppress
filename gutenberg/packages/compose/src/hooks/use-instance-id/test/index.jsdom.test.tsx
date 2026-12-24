import { describe, expect, it, vi } from 'vitest';
import { act, render, screen } from '@testing-library/react';
import { Suspense, lazy } from '@wordpress/element';
import type { ComponentType } from 'react';
import { hydrateRoot } from 'react-dom/client';
import { renderToString } from 'react-dom/server';
import useInstanceId from '../';

describe( 'useInstanceId', () => {
	const TestComponent = () => {
		return useInstanceId( TestComponent );
	};

	it( 'should manage ids', async () => {
		const { container, rerender } = render( <TestComponent /> );

		expect( container ).toHaveTextContent( '0' );

		rerender(
			<div>
				<TestComponent />
			</div>
		);

		expect( container ).toHaveTextContent( '1' );
	} );

	it.each( [
		[ 'without a prefix', '' ],
		[ 'with a prefix', 'app-1-' ],
	] )(
		'should keep the ids of the server when React starts again, %s',
		async ( _, identifierPrefix ) => {
			const App = ( {
				useId,
				Child,
			}: {
				useId: typeof useInstanceId;
				Child: ComponentType;
			} ) => (
				<>
					<input id={ useId( App, 'control' ) } aria-label="Name" />
					<Child />
				</>
			);
			const container = document.createElement( 'div' );
			container.innerHTML = renderToString(
				<Suspense>
					<App useId={ useInstanceId } Child={ () => null } />
				</Suspense>,
				{ identifierPrefix }
			);

			// The browser has its own copy of the module.
			vi.resetModules();
			const { default: useId } = await import( '../' );
			let onLoad = () => {};
			const Child = lazy(
				() =>
					new Promise< { default: ComponentType } >( ( resolve ) => {
						onLoad = () => resolve( { default: () => null } );
					} )
			);
			const onRecoverableError = vi.fn();
			const root = await act( async () =>
				hydrateRoot(
					document.body.appendChild( container ),
					<Suspense>
						<App useId={ useId } Child={ Child } />
					</Suspense>,
					{ identifierPrefix, onRecoverableError }
				)
			);
			await act( async () => onLoad() );

			expect( screen.getByRole( 'textbox' ) ).toHaveAttribute(
				'id',
				'control-0'
			);
			// It logs an error when an attribute is different.
			expect( console ).not.toHaveErrored();
			expect( onRecoverableError ).not.toHaveBeenCalled();

			await act( async () => root.unmount() );
			document.body.replaceChildren();
		}
	);
} );
