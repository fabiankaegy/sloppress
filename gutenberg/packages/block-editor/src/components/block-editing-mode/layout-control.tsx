import type { ReactNode } from 'react';
import { useBlockEditingMode } from '.';

/**
 * Hides a toolbar control that changes the layout of a block while people can
 * only edit its content. Blocks do not have to check that themselves.
 *
 * @param props
 * @param props.children The control.
 */
export default function LayoutControl( { children }: { children: ReactNode } ) {
	return useBlockEditingMode() === 'contentOnly' ? null : children;
}
