import { getBlockBindingsSource } from '@wordpress/blocks';
import { suspendSelect } from '@wordpress/data';
import type { SelectFunction, select as globalSelect } from '@wordpress/data';
import { shortcode as icon } from '@wordpress/icons';
import { getPlainText } from './html';
import { selectBitValue, selectOwnValue } from './select-value';
import {
	BIT_FORMAT_NAME,
	getAvailableBits,
	getBitAttributes,
	isMatch,
	parseBit,
} from './utils';
import type { Bit, BlockContext } from './utils';

const MARKER = '#wp-bit=';

const getSourceLabel = ( { name }: Bit ) =>
	getBlockBindingsSource( name )?.label ?? name;

/**
 * Returns the URL that saves a bit as the address of a link:
 * `https://example.com/tickets#wp-bit=core/post-meta&key=ticket_url`.
 *
 * @param bit      The bit.
 * @param fallback The address without the source, or an empty string.
 */
export function getBitURL( bit: Bit, fallback: string ) {
	const { value, ...attributes } = getBitAttributes( bit );
	const params = new URLSearchParams(
		Object.entries( attributes ).map( ( [ name, saved ] ) => [
			name.slice( 'data-'.length ),
			saved,
		] )
	).toString();
	return (
		fallback.split( '#' )[ 0 ] +
		MARKER +
		// Not encoded, because the Navigation block would encode it twice.
		value +
		( params && `&${ params }` )
	);
}

/**
 * Reads the bit from the address of a link.
 *
 * @param url     The URL.
 * @param context The context of the block that holds the link.
 *
 * @return The bit, or nothing when it is a normal URL or its source is gone.
 */
export function parseBitURL(
	url: string,
	context?: BlockContext
): Bit | undefined {
	const start = url.indexOf( MARKER );
	if ( start === -1 ) {
		return;
	}
	const { 'wp-bit': value, ...attributes } = Object.fromEntries(
		new URLSearchParams( url.slice( start + 1 ) )
	);
	return parseBit(
		{
			type: BIT_FORMAT_NAME,
			attributes: {
				value,
				...Object.fromEntries(
					Object.entries( attributes ).map( ( [ name, saved ] ) => [
						`data-${ name }`,
						saved,
					] )
				),
			},
		},
		context
	);
}

/**
 * Returns an address that is safe to open, or an empty string. The server does
 * the same in `_wp_get_bit_url()`.
 *
 * @param text The value of a bit, as plain text.
 */
function getSafeURL( text: string ) {
	try {
		const { protocol } = new URL( text, document.baseURI );
		return /^(https?|mailto|tel):$/.test( protocol ) ? text : '';
	} catch {
		return '';
	}
}

/**
 * Waits for the value that a link falls back to.
 *
 * @param bit     The bit.
 * @param context The context of the block that holds the link.
 */
async function getFallback( bit: Bit, context: BlockContext ) {
	while ( true ) {
		try {
			return getSafeURL(
				selectOwnValue( suspendSelect as SelectFunction, bit, context )
			);
		} catch ( reason ) {
			// It throws a promise while the value loads.
			if ( ! ( reason instanceof Promise ) ) {
				return '';
			}
			await reason;
		}
	}
}

/**
 * Bits as the address of a link, for the link control.
 */
export const bitLinks = {
	async getSuggestions(
		search: string,
		{
			isInitialSuggestions,
			context,
		}: { isInitialSuggestions: boolean; context: BlockContext }
	) {
		// In a post, most links go to other pages. In a template or a list of
		// posts, most of them go to the post.
		if (
			isInitialSuggestions &&
			context.postId &&
			context.queryId === undefined
		) {
			return [];
		}
		return Promise.all(
			getAvailableBits( context, [ 'url' ] )
				.filter( ( bit ) =>
					isMatch( search, bit.field.label, getSourceLabel( bit ) )
				)
				.map( async ( bit ) => ( {
					title: bit.field.label,
					url: getBitURL( bit, await getFallback( bit, context ) ),
					typeLabel: getSourceLabel( bit ),
					icon,
					// The link may have been one to a post.
					id: undefined,
					type: undefined,
					kind: undefined,
				} ) )
		);
	},

	selectPreview(
		select: typeof globalSelect,
		url: string,
		context: BlockContext
	) {
		const bit = parseBitURL( url, context );
		if ( ! bit ) {
			return;
		}
		const value = selectBitValue( select as SelectFunction, bit, context );
		const current = getSafeURL( getPlainText( value || '' ) );
		return {
			title: bit.field.label,
			...( current ? { url: current } : { info: getSourceLabel( bit ) } ),
		};
	},
};
