import { beforeEach, describe, expect, it, vi } from 'vitest';
import { act, render, screen } from '@testing-library/react';
import { SlotFillProvider } from '@wordpress/components';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import type { DataRegistry } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { store as viewportStore } from '@wordpress/viewport';
import ComplementaryArea from '..';
import { store as interfaceStore } from '../../../store';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

describe( 'ComplementaryArea', () => {
	let registry: DataRegistry;
	const setIsSmall = ( isSmall: boolean ) =>
		act( async () => {
			registry
				.dispatch( viewportStore )
				.setIsMatching( { '< medium': isSmall } );
		} );
	const renderArea = () =>
		render(
			<RegistryProvider value={ registry }>
				<SlotFillProvider>
					<ComplementaryArea
						scope="my-plugin"
						identifier="my-plugin/settings"
						title="Settings"
						isActiveByDefault
					>
						Content
					</ComplementaryArea>
					<ComplementaryArea.Slot scope="my-plugin" />
				</SlotFillProvider>
			</RegistryProvider>
		);

	beforeEach( () => {
		registry = createRegistry();
		[ interfaceStore, preferencesStore, viewportStore ].forEach(
			registry.register
		);
	} );

	it( 'is open by default when there is room for it', async () => {
		await setIsSmall( true );
		renderArea();
		expect( screen.queryByText( 'Content' ) ).not.toBeInTheDocument();

		await setIsSmall( false );
		expect( screen.getByText( 'Content' ) ).toBeVisible();
	} );

	it( 'closes each time the viewport gets small', async () => {
		renderArea();
		expect( screen.getByText( 'Content' ) ).toBeVisible();

		await setIsSmall( true );
		await vi.waitFor( () =>
			expect( screen.queryByText( 'Content' ) ).not.toBeInTheDocument()
		);
		await act( async () => {
			registry
				.dispatch( interfaceStore )
				.enableComplementaryArea( 'my-plugin', 'my-plugin/settings' );
		} );
		expect( screen.getByText( 'Content' ) ).toBeVisible();

		await setIsSmall( false );
		expect( screen.getByText( 'Content' ) ).toBeVisible();

		await setIsSmall( true );
		await vi.waitFor( () =>
			expect( screen.queryByText( 'Content' ) ).not.toBeInTheDocument()
		);
	} );
} );
