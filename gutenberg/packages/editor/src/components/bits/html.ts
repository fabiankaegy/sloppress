import { decodeEntities } from '@wordpress/html-entities';

// The same elements as `_wp_get_bit_value_html()`.
const ALLOWED_ELEMENTS =
	'a,abbr,b,bdi,bdo,cite,code,em,i,kbd,mark,q,s,small,span,strong,sub,sup,time,u';

function parse( html: string ) {
	const { body } = document.implementation.createHTMLDocument( '' );
	body.innerHTML = html;
	return body;
}

/**
 * Keeps the elements that can be part of a sentence, without attributes. The
 * value of a custom field may be written by someone who is not trusted, and
 * only the server sanitizes it.
 *
 * @param html The HTML.
 */
export function sanitizeInlineHTML( html: string ) {
	if ( ! html.includes( '<' ) ) {
		return html;
	}
	const body = parse( html );
	for ( const element of body.querySelectorAll( 'script,style,template' ) ) {
		element.remove();
	}
	for ( const element of body.querySelectorAll( '*' ) ) {
		if ( ! element.matches( ALLOWED_ELEMENTS ) ) {
			element.replaceWith( ...element.childNodes );
			continue;
		}
		for ( const { name } of [ ...element.attributes ] ) {
			element.removeAttribute( name );
		}
	}
	return body.innerHTML;
}

export function getPlainText( html: string ) {
	return html.includes( '<' )
		? ( parse( html ).textContent ?? '' )
		: decodeEntities( html );
}

export function escapeText( text: string ) {
	return text
		.replaceAll( '&', '&amp;' )
		.replaceAll( '<', '&lt;' )
		.replaceAll( '>', '&gt;' );
}
