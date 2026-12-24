import { act, renderHook } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import type { MenuState } from '../types';
import { useMenuHistory } from '../use-menu-history';

const saved: MenuState = {
	name: 'Main',
	items: [],
	locations: [],
	hasNewPages: false,
};

describe( 'useMenuHistory()', () => {
	it( 'takes back the letters of a name in one step', () => {
		const { result } = renderHook( () => useMenuHistory( saved ) );
		act( () => result.current.change( { hasNewPages: true } ) );
		act( () => result.current.change( { name: 'M' }, 'name' ) );
		act( () => result.current.change( { name: 'My' }, 'name' ) );
		expect( result.current.state.name ).toBe( 'My' );

		act( () => result.current.undo( -1 ) );
		expect( result.current.state ).toEqual( {
			...saved,
			hasNewPages: true,
		} );
		act( () => result.current.undo( 1 ) );
		expect( result.current.state.name ).toBe( 'My' );
		expect( result.current.canRedo ).toBe( false );
	} );

	it( 'has nothing to take back without a change', () => {
		const { result } = renderHook( () => useMenuHistory( saved ) );
		act( () => result.current.change( { name: 'Main' } ) );
		expect( result.current.canUndo ).toBe( false );
		act( () => result.current.undo( -1 ) );
		expect( result.current.state ).toBe( saved );
	} );

	it( 'forgets what someone took back after another change', () => {
		const { result } = renderHook( () => useMenuHistory( saved ) );
		act( () => result.current.change( { name: 'One' } ) );
		act( () => result.current.undo( -1 ) );
		act( () => result.current.change( { name: 'Two' } ) );
		expect( result.current.canRedo ).toBe( false );
		act( () => result.current.undo( -1 ) );
		expect( result.current.state.name ).toBe( 'Main' );
	} );
} );
