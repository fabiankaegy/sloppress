import { forwardRef } from 'react';
import { useMenuRootContext } from '../root/MenuRootContext.mjs';
import { MenuPortal as Original } from './MenuPortal.mjs';

export const MenuPortal = forwardRef( function MenuPortal( props, ref ) {
	return useMenuRootContext().isClosed ? null : <Original { ...props } ref={ ref } />;
} );
