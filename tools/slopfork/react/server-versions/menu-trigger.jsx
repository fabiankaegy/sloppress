import { forwardRef, Fragment } from 'react';
import { useButton } from '../../internals/use-button/useButton.mjs';
import { useBaseUiId } from '../../internals/useBaseUiId.mjs';
import { useRenderElement } from '../../internals/useRenderElement.mjs';
import { pressableTriggerOpenStateMapping } from '../../utils/popupStateMapping.mjs';
import { useMenuRootContext } from '../root/MenuRootContext.mjs';
import { MenuTrigger as Original } from './MenuTrigger.mjs';

export const MenuTrigger = forwardRef( function MenuTrigger( props, ref ) {
	const root = useMenuRootContext( true );
	if ( ! root?.isClosed || props.handle ) {
		return <Original { ...props } ref={ ref } />;
	}
	const { render, className, style, nativeButton = true, openOnHover, delay, closeDelay, handle, payload, ...elementProps } = props;
	const id = useBaseUiId( props.id );
	const disabled = props.disabled || root.disabled;
	const { getButtonProps, buttonRef } = useButton( { disabled, native: nativeButton } );
	delete elementProps.disabled;
	delete elementProps.id;
	const element = useRenderElement( 'button', props, {
		state: { disabled, open: false },
		ref: [ ref, buttonRef ],
		props: [ { 'aria-haspopup': 'menu', 'aria-expanded': false, id }, elementProps, getButtonProps ],
		stateAttributesMapping: pressableTriggerOpenStateMapping,
	} );
	return <Fragment key={ id }>{ element }</Fragment>;
} );
