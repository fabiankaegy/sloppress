import { cloneElement, createElement } from 'react';
import { mergeObjects } from '@base-ui/utils/mergeObjects';
import { mergeClassNames, mergeProps, mergePropsN } from '../merge-props/index.mjs';
import { getStateAttributesProps } from './getStateAttributesProps.mjs';
import { unwrapLazyRenderProp } from './useRenderElement.mjs';

export { unwrapLazyRenderProp } from './useRenderElement.mjs';

const EMPTY = {};

export function useRenderElement( tag, { render, className, style }, { enabled, state, props: ownProps, stateAttributesMapping } = EMPTY ) {
	if ( enabled === false ) {
		return null;
	}
	let props = Array.isArray( ownProps ) ? mergePropsN( ownProps ) : mergeProps( ownProps );
	// These are the first ones, so that the others can replace them.
	props = state ? { ...getStateAttributesProps( state, stateAttributesMapping ), ...props } : { ...props };
	const ownClassName = typeof className === 'function' ? className( state ?? EMPTY ) : className;
	const ownStyle = typeof style === 'function' ? style( state ?? EMPTY ) : style;
	if ( ownClassName !== undefined ) {
		props.className = mergeClassNames( props.className, ownClassName );
	}
	if ( ownStyle !== undefined ) {
		props.style = mergeObjects( props.style, ownStyle );
	}
	if ( typeof render === 'function' ) {
		return render( props, state ?? EMPTY );
	}
	if ( render ) {
		const element = unwrapLazyRenderProp( render );
		const merged = mergeProps( props, element.props );
		merged.ref = props.ref;
		return cloneElement( element, merged );
	}
	if ( tag === 'button' ) {
		return createElement( 'button', { type: 'button', ...props } );
	}
	return createElement( tag, tag === 'img' ? { alt: '', ...props } : props );
}
