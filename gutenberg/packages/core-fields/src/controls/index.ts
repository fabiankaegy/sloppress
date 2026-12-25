/**
 * Script module of the controls that need more than DataForm has, such as the
 * media library: `@wordpress/core-fields/controls`.
 *
 * A field names its control in PHP, as in `'Edit' => array( 'control' => 'image' )`.
 * WordPress then registers this module for the field, so it only loads when
 * a form has such a field. The fields of a `group` or a `repeater` can use these
 * controls as well.
 */

import { createElement } from '@wordpress/element';
import type { Field } from '@wordpress/dataviews';
import { link } from './link';
import { media } from './media';
import { relation } from './relation';
import { richText } from './rich-text';
import type { Control, ControlConfig } from './types';

export type { ControlConfig } from './types';

const CONTROLS: Record< ControlConfig[ 'control' ], Control< any > > = {
	file: media,
	gallery: media,
	image: media,
	link,
	relation,
	richText,
};

/**
 * Returns the components for a field that names one of the controls.
 *
 * @param field The field, as registered in PHP.
 */
export default function getControlParts(
	field: Omit< Partial< Field< any > >, 'Edit' > & { Edit?: unknown }
): Partial< Field< any > > {
	const config = (
		typeof field.Edit === 'string' ? { control: field.Edit } : field.Edit
	) as { control: string; fields?: Field< any >[] } | undefined;

	if ( config?.fields ) {
		return {
			Edit: {
				...config,
				fields: config.fields.map( ( nestedField ) => ( {
					...nestedField,
					...getControlParts( nestedField ),
				} ) ),
			} as Field< any >[ 'Edit' ],
		};
	}

	const control = CONTROLS[ config?.control as ControlConfig[ 'control' ] ];
	return control
		? {
				Edit: ( props ) =>
					createElement( control.Edit, { ...props, config } ),
				render: ( props ) =>
					createElement( control.render, { ...props, config } ),
			}
		: {};
}

/**
 * Requests what a control needs to show a value right away.
 *
 * @param config The configuration of the control.
 * @param value  The value of the field.
 */
export async function prepareControl( config: ControlConfig, value: unknown ) {
	await CONTROLS[ config.control ].prepare?.( config, value );
}
