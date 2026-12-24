'use client';

import { __, sprintf } from '@wordpress/i18n';

/** PHP has no `window`, so this block is not in the HTML. The browser renders it. */
export default function Window( { blockProps } ) {
	return <p { ...blockProps }>{ sprintf( __( 'This window is %d pixels wide.' ), window.innerWidth ) }</p>;
}
