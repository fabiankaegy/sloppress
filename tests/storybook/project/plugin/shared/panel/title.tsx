import type { ReactNode } from 'react';

/** Files with the same name are normal. An optional `children` has a text, because a component is often empty without it. */
export function Title( { text, children }: { text: string; children?: ReactNode } ) {
	return <h2>{ text } of the panel: { children }</h2>;
}
