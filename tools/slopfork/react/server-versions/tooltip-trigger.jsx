import { forwardRef } from 'react';
import { useBaseUiId } from '../../internals/useBaseUiId.mjs';
import { useRenderElement } from '../../internals/useRenderElement.mjs';
import { triggerOpenStateMapping } from '../../utils/popupStateMapping.mjs';
import { useTooltipRootContext } from '../root/TooltipRootContext.mjs';
import { TooltipTrigger as Original } from './TooltipTrigger.mjs';
import * as TooltipTriggerDataAttributes from './TooltipTriggerDataAttributes.mjs';

export const TooltipTrigger = forwardRef( function TooltipTrigger( props, ref ) {
	const root = useTooltipRootContext( true );
	if ( ! root?.isClosed || props.handle ) {
		return <Original { ...props } ref={ ref } />;
	}
	const { render, className, style, handle, payload, disabled, delay, closeOnClick, closeDelay, id: idProp, ...elementProps } = props;
	const id = useBaseUiId( idProp );
	return useRenderElement( 'button', props, {
		state: { open: false },
		ref,
		props: [
			{
				id,
				[ TooltipTriggerDataAttributes.triggerDisabled ]: disabled ? '' : undefined,
				'data-base-ui-tooltip-trigger': disabled ? undefined : '',
			},
			elementProps,
		],
		stateAttributesMapping: triggerOpenStateMapping,
	} );
} );
