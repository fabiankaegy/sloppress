import { forwardRef } from 'react';
import type { LampProps } from './types';

/** The name of the component is not the one of its function, and its type is in another file. */
export const Lamp = forwardRef< HTMLSpanElement, LampProps >( function UnforwardedLamp( { color }, ref ) {
	return <span ref={ ref }>The lamp is { color }</span>;
} );
