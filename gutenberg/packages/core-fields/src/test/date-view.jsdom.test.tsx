import { render } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import DateView from '../post_type_supports/date/view';

describe( 'DateView', () => {
	const date = '2026-01-02T03:04:05';

	it.each( [
		[ 'pending', date, /^Modified: / ],
		[ 'in-review', date, /^Modified: / ],
		[ 'in-review', '2026-05-06T07:08:09', /^Jan/ ],
		[ 'publish', date, /^Published: / ],
	] )(
		'words the date of a post with the status %s',
		( status, modified, expected ) => {
			const { container } = render(
				<DateView item={ { status, date, modified } } />
			);

			expect( container ).toHaveTextContent( new RegExp( expected ) );
		}
	);
} );
