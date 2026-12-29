import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import { StrictMode, useRef } from '@wordpress/element';
import { store as blockEditorStore } from '../../../store';
import { useShowHoveredOrFocusedGestures } from '../utils';

function Toolbar() {
	const ref = useRef< HTMLDivElement >( null );
	const gestures = useShowHoveredOrFocusedGestures( { ref } );
	return <div ref={ ref } data-testid="toolbar" { ...gestures } />;
}

describe( 'useShowHoveredOrFocusedGestures', () => {
	const name = 'core/test-toolbar';

	beforeAll( () => {
		registerBlockType( name, {
			apiVersion: 3,
			title: 'Test',
			category: 'text',
			attributes: {},
			save: () => null,
		} );
	} );

	afterAll( () => {
		unregisterBlockType( name );
	} );

	function setUp() {
		const registry = createRegistry();
		registry.register( blockEditorStore );
		const block = createBlock( name );
		registry.dispatch( blockEditorStore ).insertBlock( block );
		registry.dispatch( blockEditorStore ).selectBlock( block.clientId );
		return {
			registry,
			clientId: block.clientId,
			isHighlighted: () =>
				registry
					.select( blockEditorStore )
					.isBlockHighlighted( block.clientId ),
		};
	}

	it( 'keeps a highlight that something else started', () => {
		const { registry, clientId, isHighlighted } = setUp();
		registry
			.dispatch( blockEditorStore )
			.toggleBlockHighlight( clientId, true );

		// Strict mode runs the cleanup of the effects when it mounts too.
		const { unmount } = render(
			<StrictMode>
				<RegistryProvider value={ registry }>
					<Toolbar />
				</RegistryProvider>
			</StrictMode>
		);
		expect( isHighlighted() ).toBe( true );

		unmount();
		expect( isHighlighted() ).toBe( true );
	} );

	it( 'ends its own highlight when it unmounts', () => {
		const { registry, isHighlighted } = setUp();
		const { unmount } = render(
			<RegistryProvider value={ registry }>
				<Toolbar />
			</RegistryProvider>
		);
		fireEvent.mouseMove( screen.getByTestId( 'toolbar' ) );
		expect( isHighlighted() ).toBe( true );

		unmount();
		expect( isHighlighted() ).toBe( false );
	} );
} );
