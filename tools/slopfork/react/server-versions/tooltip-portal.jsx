import { forwardRef } from 'react';
import { useTooltipRootContext } from '../root/TooltipRootContext.mjs';
import { TooltipPortal as Original } from './TooltipPortal.mjs';

export const TooltipPortal = forwardRef( function TooltipPortal( props, ref ) {
	return useTooltipRootContext().isClosed ? null : <Original { ...props } ref={ ref } />;
} );
