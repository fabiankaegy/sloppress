import { useEffect, useState } from '@wordpress/element';

/**
 * Lazy control resolver substituted for `dataform-controls` inside the shared
 * `admin-app-dataviews` bundle so list screens do not load `@daypicker/react`
 * or `DataForm` controls unless a filter control or Quick Edit actually renders.
 *
 * @param field    Field configuration.
 * @param fallback Default control type name or component.
 */
export function getControl( field: any, fallback: any ) {
	if ( field.Edit === null ) {
		return null;
	}
	if ( typeof field.Edit === 'function' ) {
		return field.Edit;
	}
	if ( field.Edit === undefined && ! fallback ) {
		return null;
	}
	return function LazyDataFormControl( props: any ) {
		const [ getRealControl, setGetRealControl ] = useState<
			( ( f: any, fb: any ) => any ) | undefined
		>( () => ( window as any ).wp?.adminAppDataForm?.getControl );

		useEffect( () => {
			if ( getRealControl ) {
				return;
			}
			const loader = ( window as any ).wp?.adminApp?.loadBundle;
			if ( loader ) {
				void loader( 'quick-edit' ).then( () => {
					const fn = ( window as any ).wp?.adminAppDataForm
						?.getControl;
					if ( fn ) {
						setGetRealControl( () => fn );
					}
				} );
			}
		}, [ getRealControl ] );

		if ( ! getRealControl ) {
			return null;
		}
		const Control = getRealControl( field, fallback );
		return Control ? <Control { ...props } /> : null;
	};
}

export function isBuiltInControl() {
	return false;
}
