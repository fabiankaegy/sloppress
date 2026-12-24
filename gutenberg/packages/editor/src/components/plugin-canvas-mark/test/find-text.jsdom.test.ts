import { describe, expect, it } from 'vitest';
import type { select as globalSelect } from '@wordpress/data';
import { RichTextData } from '@wordpress/rich-text';
import { findText } from '../use-text-highlight';

const attributes = {
	className: 'very-wide',
	value: RichTextData.fromHTMLString( 'A <strong>ve</strong>ry good quote' ),
	citation: RichTextData.fromHTMLString( 'Somebody very wise' ),
};
const select = ( () => ( {
	getBlockAttributes: ( clientId: string ) =>
		clientId === 'quote' ? attributes : null,
	getEditedPostAttribute: () => 'A very good title',
} ) ) as unknown as typeof globalSelect;

describe( 'findText', () => {
	it.each( [
		[ 'very', 'quote', { attributeKey: 'value', start: 2, end: 6 } ],
		[ 'wise', 'quote', { attributeKey: 'citation', start: 14, end: 18 } ],
		[ 'very', undefined, { attributeKey: 'content', start: 2, end: 6 } ],
		[ 'bad', 'quote', undefined ],
		[ 'very', 'removed', undefined ],
	] )( 'finds "%s" in %s', ( text, clientId, range ) => {
		expect( findText( select, text, clientId ) ).toEqual( range );
	} );
} );
