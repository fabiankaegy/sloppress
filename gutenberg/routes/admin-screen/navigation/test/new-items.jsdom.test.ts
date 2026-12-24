import { describe, expect, it } from 'vitest';
import {
	changeBlock,
	changeItem,
	copyItem,
	createFolder,
	createLink,
	getAddress,
	isAddress,
	isLocal,
} from '../new-items';

describe( 'getAddress()', () => {
	it.each( [
		[ 'https://example.org/a', 'https://example.org/a' ],
		[ ' example.org ', 'https://example.org' ],
		[ 'www.example.co.uk/a?b=1', 'https://www.example.co.uk/a?b=1' ],
		[ '/about', '/about' ],
		[ '#team', '#team' ],
		[ 'tel:+4312345', 'tel:+4312345' ],
		[ 'me@example.org', 'mailto:me@example.org' ],
		[ 'About us', null ],
		[ 'About', null ],
		[ 'https://', null ],
		[ 'javascript:alert(1)', null ],
		[ '', null ],
	] )( 'reads "%s"', ( text, address ) => {
		expect( getAddress( text ) ).toBe( address );
	} );

	it( 'knows when a text can also be a name', () => {
		expect( isAddress( 'node.js' ) ).toBe( false );
		expect( isAddress( 'www.example.org' ) ).toBe( true );
		expect( isAddress( 'Note: this' ) ).toBe( false );
	} );

	it( 'knows the addresses of this site', () => {
		expect( isLocal( '/about' ) ).toBe( true );
		expect( isLocal( `${ window.location.origin }/about` ) ).toBe( true );
		expect( isLocal( '//example.org' ) ).toBe( false );
		expect( isLocal( `${ window.location.origin }.example.org` ) ).toBe(
			false
		);
	} );
} );

describe( 'items', () => {
	it( 'gives a link a label that people can read', () => {
		expect( createLink( 'https://www.example.org/' ).info.label ).toBe(
			'example.org'
		);
		expect( createLink( '/' ).info.label ).toBe( '/' );
		expect( createLink( '/?a=1&b' ).attrs.label ).toBe( '/?a=1&amp;b' );
	} );

	it( 'gives each copy an ID of its own', () => {
		const folder = {
			...createFolder( 'Folder' ),
			children: [ createLink( '/' ) ],
		};
		const copy = copyItem( folder );
		expect( copy.uid ).not.toBe( folder.uid );
		expect( copy.children[ 0 ].uid ).not.toBe( folder.children[ 0 ].uid );
	} );

	it( 'turns a link into a folder, and back', () => {
		const link = createLink( '/about' );
		const folder = changeItem( link, { url: '' } );
		expect( folder.info.kind ).toBe( 'folder' );
		expect( folder.attrs ).not.toHaveProperty( 'url' );
		expect( folder.info.label ).toBe( '/about' );
		expect( changeItem( folder, { url: '/team' } ).info.kind ).toBe(
			'link'
		);
	} );

	it( 'saves a name as HTML', () => {
		const item = changeItem( createFolder( '' ), { label: 'A <b> & c' } );
		expect( item.attrs.label ).toBe( 'A &lt;b&gt; &amp; c' );
		expect( item.info.label ).toBe( 'A <b> & c' );
	} );

	it( 'does not store the default value of a block', () => {
		const block = {
			...createLink( '/' ),
			attrs: { label: 'Find' },
			info: {
				kind: 'block' as const,
				kindLabel: 'Block',
				label: 'Search',
				fields: [
					{
						id: 'label',
						type: 'text' as const,
						label: 'Label',
						default: null,
					},
				],
			},
		};
		expect( changeBlock( block, 'label', 'Go' ).attrs.label ).toBe( 'Go' );
		expect( changeBlock( block, 'label', '' ).attrs ).toEqual( {} );
	} );
} );
