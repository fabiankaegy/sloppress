import type { ReactNode } from 'react';
import { afterAll, beforeAll, expect, test } from 'vitest';
import { renderHook } from '@testing-library/react';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { createRegistry, RegistryProvider } from '@wordpress/data';
import useAddItem from '../use-add-item';
import { store as blockEditorStore } from '../../store';

beforeAll( () => {
	const settings = {
		apiVersion: 3,
		title: 'Test',
		category: 'design',
		supports: { layout: true },
		edit: () => null,
		save: () => null,
	};
	registerBlockType( 'test/group', {
		...settings,
		attributes: {
			metadata: { type: 'object' },
			layout: { type: 'object' },
		},
	} as never );
	registerBlockType( 'test/paragraph', {
		...settings,
		category: 'text',
		attributes: { content: { type: 'string', role: 'content' } },
	} as never );
} );

afterAll( () => {
	unregisterBlockType( 'test/group' );
	unregisterBlockType( 'test/paragraph' );
} );

test.each( [
	{ names: [ 'Plan', 'Plan' ], label: 'Add Plan' },
	{ names: [ 'Basic', 'Pro' ], label: 'Add another' },
	{ names: [ undefined, undefined ], label: 'Add another' },
] )( 'says "$label" for items with the names $names', ( { names, label } ) => {
	const items = names.map( ( name ) =>
		createBlock( 'test/group', { metadata: { name } }, [
			createBlock( 'test/paragraph' ),
		] )
	);
	const pattern = createBlock(
		'test/group',
		{
			metadata: { patternName: 'theme/plans' },
			layout: { type: 'grid' },
		},
		items
	);
	const registry = createRegistry();
	registry.register( blockEditorStore );
	const { resetBlocks, updateBlockListSettings } =
		registry.dispatch( blockEditorStore );
	resetBlocks( [ pattern ] );
	// Nothing is rendered, which would do this.
	for ( const { clientId } of [ pattern, ...items ] ) {
		updateBlockListSettings( clientId, {} );
	}
	const wrapper = ( { children }: { children: ReactNode } ) => (
		<RegistryProvider value={ registry }>{ children }</RegistryProvider>
	);

	const { result } = renderHook( () => useAddItem( items[ 1 ].clientId ), {
		wrapper,
	} );
	expect( result.current?.label ).toBe( label );
} );
