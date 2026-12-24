import { expect, test } from 'vitest';
import getAddLabel from '../get-add-label';

test.each( [
	[ 'Add Plan', false, 'Add plan' ],
	[ 'Add Team member', false, 'Add team member' ],
	[ 'Add FAQ', false, 'Add FAQ' ],
	[ 'Add Team Berlin', false, 'Add Team Berlin' ],
	[ 'Add List Item', true, 'Add list item' ],
	[ 'Add Custom HTML', true, 'Add custom HTML' ],
	[ 'Plan hinzufügen', false, 'Plan hinzufügen' ],
] )( 'writes "%s" in sentence case', ( label, isBlockTitle, expected ) => {
	expect( getAddLabel( label, isBlockTitle ) ).toBe( expected );
} );
