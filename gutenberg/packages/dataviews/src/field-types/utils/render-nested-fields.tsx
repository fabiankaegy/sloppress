import type { ComponentType } from 'react';
import { useMemo } from '@wordpress/element';
import type { DataViewRenderFieldProps, Field } from '../../types';
import normalizeFields from '../index';
import { getNestedFields, getNestedItems } from './nested-fields';

/**
 * Creates the component that shows the value of a group or a repeater as text.
 *
 * @param field The field.
 */
export default function renderNestedFields< Item >(
	field: Field< Item >
): ComponentType< DataViewRenderFieldProps< Item > > {
	const { control, fields } = getNestedFields( field )!;

	return function NestedFields( { item, field: normalizedField } ) {
		const nestedFields = useMemo( () => normalizeFields( fields ), [] );
		const items = getNestedItems(
			control,
			normalizedField.getValue( { item } )
		);

		// Where there is only room for a line, the styles show the first field of
		// each item, which is also its title in the control.
		return (
			<div
				className={ `dataviews-controls__nested-list is-${ control }` }
			>
				{ items.map( ( nestedItem, index ) => (
					<dl
						key={ index }
						className="dataviews-controls__nested-values"
					>
						{ nestedFields
							.filter(
								( nestedField ) =>
									nestedField.isVisible?.( nestedItem ) !==
									false
							)
							.map( ( nestedField ) => (
								<div key={ nestedField.id }>
									<dt>{ nestedField.label }</dt>
									<dd>
										<nestedField.render
											item={ nestedItem }
											field={ nestedField }
										/>
									</dd>
								</div>
							) ) }
					</dl>
				) ) }
			</div>
		);
	};
}
