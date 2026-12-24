import { useBaseUiId } from '../../internals/useBaseUiId.mjs';
import { TooltipRoot as Original } from './TooltipRoot.mjs';
import { TooltipRootContext } from './TooltipRootContext.mjs';

const CLOSED = { isClosed: true };

export function TooltipRoot( props ) {
	const { children, trackCursorAxis = 'none' } = props;
	if ( props.open || props.defaultOpen || props.handle || trackCursorAxis !== 'none' || typeof children === 'function' ) {
		return <Original { ...props } />;
	}
	return <ClosedTooltip>{ children }</ClosedTooltip>;
}

function ClosedTooltip( { children } ) {
	useBaseUiId();
	return (
		<TooltipRootContext.Provider value={ CLOSED }>
			{ undefined }
			{ undefined }
			{ children }
		</TooltipRootContext.Provider>
	);
}
