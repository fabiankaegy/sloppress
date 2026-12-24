import { mergeProps } from '../../merge-props/index.mjs';
import { useFocusableWhenDisabled } from '../../utils/useFocusableWhenDisabled.mjs';
import { useCompositeRootContext } from '../composite/root/CompositeRootContext.mjs';

const noop = () => {};
/** A component could check if there is one. */
const HANDLERS = { onClick: noop, onMouseDown: noop, onKeyDown: noop, onKeyUp: noop, onPointerDown: noop };
const NATIVE = { ...HANDLERS, type: 'button' };
const OTHER = { ...HANDLERS, role: 'button' };

export function useButton( { disabled = false, focusableWhenDisabled, tabIndex = 0, native = true, composite } = {} ) {
	const root = useCompositeRootContext( true );
	const { props } = useFocusableWhenDisabled( {
		focusableWhenDisabled,
		disabled,
		composite: composite ?? root !== undefined,
		tabIndex,
		isNativeButton: native,
	} );
	return {
		getButtonProps: ( externalProps ) => mergeProps( native ? NATIVE : OTHER, props, externalProps ),
		buttonRef: noop,
	};
}
