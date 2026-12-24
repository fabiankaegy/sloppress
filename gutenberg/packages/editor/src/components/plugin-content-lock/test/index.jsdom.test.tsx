import { render } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { select, subscribe } from '@wordpress/data';
import PluginContentLock from '..';
import { store as editorStore } from '../../../store';
import { unlock } from '../../../lock-unlock';

const isLocked = () => select( editorStore ).isPostContentLocked();
const getMessage = () =>
	unlock( select( editorStore ) ).getPostContentLockMessage();

describe( 'PluginContentLock', () => {
	let unsubscribe = () => {};
	afterEach( () => unsubscribe() );

	it( 'locks the content while it is rendered', () => {
		const { rerender, unmount } = render(
			<PluginContentLock>Alex is reviewing.</PluginContentLock>
		);
		expect( isLocked() ).toBe( true );
		expect( getMessage() ).toBe( 'Alex is reviewing.' );

		// A new sentence does not unlock the content in between.
		const states = vi.fn();
		unsubscribe = subscribe( () => states( isLocked() ), editorStore );
		rerender( <PluginContentLock>Kim is reviewing.</PluginContentLock> );
		expect( getMessage() ).toBe( 'Kim is reviewing.' );
		expect( states ).not.toHaveBeenCalledWith( false );

		unmount();
		expect( isLocked() ).toBe( false );
	} );
} );
