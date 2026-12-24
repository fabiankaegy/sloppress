/** Tells primitives in server components about their block. */

import { attributes, icon } from '@wordpress/react-server';

export { attributes as useAttributes, icon as useIcon };

/** Without context, PHP keeps the attributes for what this component returns. */
export function Attributes( { value, children } ) {
	attributes( value );
	return children;
}
