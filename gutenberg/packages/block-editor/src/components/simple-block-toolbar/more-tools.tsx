import clsx from 'clsx';
import { ToolbarButton } from '@wordpress/components';
import { useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { MenuEntry } from './menu';

// Everything that somebody can see and use, apart from the main actions.
const OTHER_CONTROLS = [ 'button', 'a[href]', 'input', 'select' ]
	.map(
		( selector ) =>
			`${ selector }:not([data-is-primary], [aria-hidden], [hidden] *)`
	)
	.join();

const MAXIMUM = 2;

/**
 * Shows the controls that cannot move to the Options menu, because they do not
 * use the components for toolbars. When there are too many, a button shows and
 * hides them.
 *
 * @param props
 * @param props.children
 */
export default function MoreTools( { children }: { children: ReactNode } ) {
	const ref = useRef< HTMLDivElement >( null );
	const [ count, setCount ] = useState( 0 );
	const [ isExpanded, setIsExpanded ] = useState( false );
	const hasToggle = count > MAXIMUM;

	useLayoutEffect( () => {
		const element = ref.current!;
		const update = () =>
			setCount( element.querySelectorAll( OTHER_CONTROLS ).length );
		update();
		const observer = new window.MutationObserver( update );
		observer.observe( element, { childList: true, subtree: true } );
		return () => observer.disconnect();
	}, [] );

	return (
		<>
			<div
				ref={ ref }
				className={ clsx(
					'block-editor-simple-block-toolbar__controls',
					{ 'is-collapsed': hasToggle && ! isExpanded }
				) }
			>
				<MenuEntry isCollapsed={ hasToggle && ! isExpanded }>
					{ children }
				</MenuEntry>
			</div>
			{ hasToggle && (
				<ToolbarButton
					aria-expanded={ isExpanded }
					onClick={ () => setIsExpanded( ! isExpanded ) }
				>
					{ __( 'More tools' ) }
				</ToolbarButton>
			) }
		</>
	);
}
