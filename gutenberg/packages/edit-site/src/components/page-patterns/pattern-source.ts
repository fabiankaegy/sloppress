import { __, _x } from '@wordpress/i18n';
import type { Field, View } from '@wordpress/dataviews';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { unlock } from '../../lock-unlock';
import type { PatternItem } from './types';

const { patternFilterRules } = unlock( blockEditorPrivateApis );

/**
 * The default view in `_wp_get_entity_view_config_posttype_wp_block()` filters
 * by this field.
 */
export const sourceField: Field< PatternItem > = {
	id: 'source',
	type: 'text',
	label: _x( 'Source', 'pattern' ),
	getValue: ( { item } ) => patternFilterRules.getPatternSource( item ),
	elements: [
		{ value: 'user', label: __( 'User' ) },
		{ value: 'theme', label: __( 'Theme & Plugins' ) },
		{ value: 'directory', label: __( 'Pattern Directory' ) },
	],
	filterBy: { operators: [ 'isAny' ], isPrimary: true },
	enableSorting: false,
	readOnly: true,
};

/**
 * Returns the sources that a view is limited to, if it is.
 *
 * @param view The view.
 */
export const getViewSources = ( view: View ): string[] | undefined => {
	const value = view.filters?.find(
		( { field } ) => field === sourceField.id
	)?.value;
	return value?.length ? value : undefined;
};
