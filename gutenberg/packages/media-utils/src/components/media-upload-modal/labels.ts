import { __ } from '@wordpress/i18n';

export interface LabelArgs {
	title?: string;
	buttonLabel?: string;
	allowedTypes?: string[];
	multiple?: boolean;
	value?: number | number[];
	gallery?: boolean;
	featuredImageFlow?: boolean;
}

/**
 * Returns the title of the dialog, and what its button says that it does.
 *
 * @param args What the dialog is for.
 * @return The labels.
 */
export function getLabels( args: LabelArgs ): {
	title: string;
	buttonLabel: string;
} {
	const { allowedTypes = [], multiple, value, gallery } = args;
	const hasValue = Array.isArray( value ) ? value.length > 0 : !! value;
	const [ type, ...others ] = new Set(
		allowedTypes.map( ( allowed ) => allowed.split( '/' )[ 0 ] )
	);
	let title = args.title;
	let buttonLabel = args.buttonLabel;
	if ( args.featuredImageFlow ) {
		title ??= __( 'Featured image' );
		buttonLabel ??= __( 'Set featured image' );
	} else if ( gallery ) {
		title ??= hasValue ? __( 'Edit gallery' ) : __( 'Create gallery' );
		buttonLabel ??= hasValue
			? __( 'Update gallery' )
			: __( 'Create gallery' );
	} else if ( multiple ) {
		buttonLabel ??= __( 'Select' );
	} else if ( type === 'image' && ! others.length ) {
		buttonLabel ??= hasValue ? __( 'Replace image' ) : __( 'Add image' );
	} else if ( hasValue ) {
		buttonLabel ??= __( 'Replace file' );
	}
	return {
		title: title ?? __( 'Select media' ),
		buttonLabel: buttonLabel ?? __( 'Select' ),
	};
}
