import clsx from 'clsx';

/** The buttons in it have the support `splitting`, so that Enter adds another one. */
export default function Buttons( { blockProps, children } ) {
	return (
		<div { ...blockProps } className={ clsx( 'wp-block-buttons', blockProps.className ) }>
			{ children }
		</div>
	);
}
