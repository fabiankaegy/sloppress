import { __ } from '@wordpress/i18n';

const getElements = () => [
	{ value: 'image', label: __( 'Images' ) },
	{ value: 'audio', label: __( 'Audio' ) },
	{ value: 'video', label: __( 'Video' ) },
	{ value: 'application', label: __( 'Documents' ) },
];

/**
 * Returns the types that people can choose from.
 *
 * @param allowedTypes The types that the block or field takes, such as `image` or `text/vtt`.
 * @return The types. With only one, there is nothing to filter.
 */
export function getTypeElements( allowedTypes?: string[] ) {
	const allowed = allowedTypes?.map( ( type ) =>
		type.split( '/' )[ 0 ].replace( 'text', 'application' )
	);
	return getElements().filter(
		( { value } ) =>
			! allowed || allowed.includes( '*' ) || allowed.includes( value )
	);
}

/**
 * Returns the types for the server, for which a text is not a document.
 *
 * @param value The value of the filter.
 */
export function toMediaTypes( value?: string | string[] ) {
	const types = [ value ?? [] ].flat();
	return types.length
		? types.flatMap( ( type ) =>
				type === 'application' ? [ type, 'text' ] : type
			)
		: undefined;
}
