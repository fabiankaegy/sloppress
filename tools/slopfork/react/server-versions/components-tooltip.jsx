import { forwardRef, isValidElement, useContext } from 'react';
import { TooltipInternalContext } from './context.mjs';
import { Tooltip as Original } from './index.mjs';

export { TOOLTIP_DELAY } from './index.mjs';

const VALUE = { isNestedInTooltip: true };

export const Tooltip = forwardRef( function Tooltip( props, ref ) {
	const { children } = props;
	if ( useContext( TooltipInternalContext ).isNestedInTooltip || ! isValidElement( children ) ) {
		return <Original { ...props } ref={ ref } />;
	}
	return (
		<TooltipInternalContext.Provider value={ VALUE }>
			{ children }
			{ null }
		</TooltipInternalContext.Provider>
	);
} );

export default Tooltip;
