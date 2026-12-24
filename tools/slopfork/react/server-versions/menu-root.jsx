import { useContext } from 'react';
import { useContextMenuRootContext } from '../../context-menu/root/ContextMenuRootContext.mjs';
import { useBaseUiId } from '../../internals/useBaseUiId.mjs';
import { useMenubarContext } from '../../menubar/MenubarContext.mjs';
import { MenuFilterProviderContext } from '../filter-provider/MenuFilterProviderContext.mjs';
import { MenuRoot as Original } from './MenuRoot.mjs';
import { MenuRootContext, useMenuRootContext } from './MenuRootContext.mjs';

export { MenuRootInternal } from './MenuRoot.mjs';

export function MenuRoot( props ) {
	const isInside = useMenuRootContext( true ) || useMenubarContext( true ) || useContextMenuRootContext( true ) || useContext( MenuFilterProviderContext );
	return isInside || props.open || props.defaultOpen || props.handle || typeof props.children === 'function' ? <Original { ...props } /> : <ClosedMenu { ...props } />;
}

function ClosedMenu( { children, disabled = false } ) {
	useBaseUiId();
	useBaseUiId();
	return (
		<MenuRootContext.Provider value={ { isClosed: true, disabled } }>
			{ undefined }
			{ children }
		</MenuRootContext.Provider>
	);
}
