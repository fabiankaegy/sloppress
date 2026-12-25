import { forwardRef } from '@wordpress/element';
import type { LampProps } from './types';

/** In WordPress projects, `forwardRef` often comes from here. This package is not installed, so the story says so. */
export const Buoy = forwardRef< HTMLSpanElement, LampProps >( ( { color }, ref ) => <span ref={ ref }>{ color }</span> );
