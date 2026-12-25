import type { ComponentPropsWithoutRef, ElementType } from 'react';

/** A type like many libraries have: nobody can read the props through it without a type checker. */
export type Extended< Props, Element extends ElementType > = Props & Omit< ComponentPropsWithoutRef< Element >, keyof Props >;

export interface LampProps {
	color: 'red' | 'green';
}
