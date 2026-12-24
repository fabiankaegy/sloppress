import { __, _x } from '@wordpress/i18n';
import type { ItemValues } from './item-form';
import type { MenuItem } from './types';

let count = 0;

/** Returns an ID that no other item has. */
const createId = () => `new-${ Date.now().toString( 36 ) }-${ ++count }`;

/**
 * Copies an item, so that a menu can have the same page twice.
 *
 * @param item The item.
 */
export const copyItem = ( item: MenuItem ): MenuItem => ( {
	...item,
	uid: createId(),
	children: item.children.map( copyItem ),
} );

/**
 * Returns the address that someone typed or pasted, or null when the text is something else.
 *
 * @param text The text.
 */
export function getAddress( text: string ) {
	const address = text.trim();
	if ( ! address || /\s/.test( address ) ) {
		return null;
	}
	if ( /^(https?:\/\/.|mailto:.|tel:.|sms:.|\/|#.|\?.)/i.test( address ) ) {
		return address;
	}
	if ( /^[^@/]+@[^@/]+\.[a-z]{2,}$/i.test( address ) ) {
		return `mailto:${ address }`;
	}
	return /^[^/.@]+(\.[^/.@]+)*\.[a-z]{2,}([/?#:].*)?$/i.test( address )
		? `https://${ address }`
		: null;
}

/**
 * Whether a text can only be an address. "node.js" can also be the name of a page.
 *
 * @param text The text.
 */
export const isAddress = ( text: string ) =>
	/^([a-z]+:|\/|#|\?|www\.)/i.test( text.trim() ) && !! getAddress( text );

/**
 * Whether an address is on this site, or could be.
 *
 * @param address The address.
 */
export const isLocal = ( address: string ) =>
	/^\/(?!\/)/.test( address ) ||
	address.startsWith( `${ window.location.origin }/` );

/**
 * Creates a link to an address. Its label is the address without what nobody reads.
 *
 * @param url The address.
 */
export function createLink( url: string ): MenuItem {
	const label =
		url
			.replace( /^(https?:\/\/(www\.)?|mailto:|tel:|sms:)/i, '' )
			.replace( /(.)\/$/, '$1' ) || url;
	return {
		uid: createId(),
		name: 'core/navigation-link',
		attrs: { label: escapeLabel( label ), url, kind: 'custom' },
		content: '',
		children: [],
		info: {
			kind: 'link',
			kindLabel: _x( 'Link', 'navigation item' ),
			label,
			viewUrl: url,
		},
	};
}

/**
 * Creates a folder, which has a name and a submenu but no address.
 *
 * @param label The name.
 */
export const createFolder = ( label: string ): MenuItem => ( {
	uid: createId(),
	name: 'core/navigation-submenu',
	attrs: { label: escapeLabel( label ), kind: 'custom' },
	content: '',
	children: [],
	info: {
		kind: 'folder',
		kindLabel: _x( 'Folder', 'navigation item' ),
		label: label || __( 'Folder' ),
	},
} );

/**
 * The block has its label as HTML.
 *
 * @param label The text.
 */
const escapeLabel = ( label: string ) =>
	label
		.replace( /&/g, '&amp;' )
		.replace( /</g, '&lt;' )
		.replace( />/g, '&gt;' );

/**
 * Returns a block with another value of one of its fields.
 *
 * @param item  The item.
 * @param name  The attribute.
 * @param value The value. The default one is not in the block, as when the editor saves it.
 */
export function changeBlock(
	item: MenuItem,
	name: string,
	value: unknown
): MenuItem {
	const { [ name ]: old, ...attrs } = item.attrs;
	const field = item.info.fields?.find( ( { id } ) => id === name );
	if ( value !== ( field?.default ?? '' ) ) {
		attrs[ name ] = value;
	}
	return { ...item, attrs };
}

/**
 * Returns an item with other settings.
 *
 * @param item   The item.
 * @param values What someone changed. The label is text.
 */
export function changeItem(
	item: MenuItem,
	values: Partial< ItemValues >
): MenuItem {
	const { label, ...changes } = values;
	const attrs: Record< string, unknown > = { ...item.attrs, ...changes };
	const info = { ...item.info };
	if ( label !== undefined ) {
		attrs.label = escapeLabel( label );
		info.label = label;
	}
	if ( changes.url !== undefined ) {
		const { kind, kindLabel } = (
			changes.url ? createLink( '' ) : createFolder( '' )
		).info;
		Object.assign( info, { kind, kindLabel, viewUrl: changes.url } );
	}
	// What is empty is not in the block, as when the editor saves it.
	for ( const name in changes ) {
		if ( ! attrs[ name ] ) {
			delete attrs[ name ];
		}
	}
	return { ...item, attrs, info };
}
