import type { JSX } from 'react';

interface ChooserProps {
	label: string;
	renderItem: ( name: string ) => JSX.Element;
}

/** Nobody can make up a value for `renderItem`. */
export function Chooser( { label, renderItem }: ChooserProps ) {
	return (
		<ul aria-label={ label }>
			<li>{ renderItem( 'One' ) }</li>
		</ul>
	);
}
