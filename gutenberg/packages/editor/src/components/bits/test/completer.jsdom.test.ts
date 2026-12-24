import { describe, expect, it, vi } from 'vitest';
import { bitCompleter } from '../completer';

vi.hoisted( () => globalThis.wpVitest.mockMatchMedia() );

describe( 'bitCompleter', () => {
	it.each( [ '', 'By ', '(', '“', 'By\u00a0' ] )(
		'opens after "%s"',
		( before ) => {
			expect( bitCompleter.allowContext( before ) ).toBe( true );
		}
	);

	it.each( [ 'https:', 'and', '/', '.' ] )(
		'does not open after "%s"',
		( before ) => {
			expect( bitCompleter.allowContext( before ) ).toBe( false );
		}
	);
} );
