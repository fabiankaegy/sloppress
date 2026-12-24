import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '../../../store';
import { create } from '../../../create';
import { registerFormatType } from '../../../register-format-type';
import { unregisterFormatType } from '../../../unregister-format-type';
import type { RichTextField } from '../../types';
import { onBeforeInput } from '../delete';

function press( inputType: string, start: number, end = start ) {
	const handleChange = vi.fn();
	const record = {
		...create( { html: 'a <data class="wp-test">b</data> c' } ),
		start,
		end,
	};
	const event = new InputEvent( 'beforeinput', {
		inputType,
		cancelable: true,
	} );
	onBeforeInput(
		{
			props: { current: { createRecord: () => record, handleChange } },
		} as unknown as RichTextField,
		event
	);
	return { text: handleChange.mock.calls[ 0 ]?.[ 0 ].text, event };
}

describe( 'delete', () => {
	beforeEach( () => {
		registerFormatType( 'test/data', {
			title: 'Data',
			tagName: 'data',
			className: 'wp-test',
			contentEditable: false,
			edit() {},
		} );
	} );

	afterEach( () => {
		unregisterFormatType( 'test/data' );
	} );

	it( 'removes the object before the caret that is not editable', () => {
		const { text, event } = press( 'deleteContentBackward', 3 );
		expect( text ).toBe( 'a  c' );
		expect( event.defaultPrevented ).toBe( true );
	} );

	it.each( [
		[ 'other text', 'deleteContentBackward', 2, 2 ],
		[ 'the text after it', 'deleteContentForward', 3, 3 ],
		[ 'a selection', 'deleteContentBackward', 3, 4 ],
	] )( 'leaves %s to the browser', ( description, type, start, end ) => {
		const { text, event } = press( type, start, end );
		expect( text ).toBeUndefined();
		expect( event.defaultPrevented ).toBe( false );
	} );
} );
