import clsx from 'clsx';
import { useState } from '@wordpress/element';
import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { unlock } from '../../lock-unlock';
import type { ResizableCoverPopoverProps } from '../types';

const RESIZABLE_BOX_ENABLE_OPTION = {
	top: false,
	right: false,
	bottom: true,
	left: false,
	topRight: false,
	bottomRight: false,
	bottomLeft: false,
	topLeft: false,
};

const { ResizableBoxPopover, getFrameScale, useBlockElement } = unlock(
	blockEditorPrivateApis
);

export default function ResizableCoverPopover( {
	className,
	height,
	minHeight,
	onResize,
	onResizeStart,
	onResizeStop,
	showHandle,
	size,
	width,
	...props
}: ResizableCoverPopoverProps ) {
	const [ isResizing, setIsResizing ] = useState( false );
	const blockElement = useBlockElement( props.clientId );
	// The canvas can be scaled down, and the height is one on the canvas.
	const scale = blockElement ? getFrameScale( blockElement ) : 1;
	const getHeight = ( element: HTMLElement ) =>
		Math.round( element.clientHeight / scale );
	const scaledSize =
		typeof size?.height === 'number'
			? { ...size, height: size.height * scale }
			: size;

	const resizableBoxProps = {
		className: clsx( className, { 'is-resizing': isResizing } ),
		enable: RESIZABLE_BOX_ENABLE_OPTION,
		onResizeStart: (
			_event: unknown,
			_direction: unknown,
			elt: HTMLElement
		) => {
			onResizeStart( getHeight( elt ) );
			onResize( getHeight( elt ) );
		},
		onResize: (
			_event: unknown,
			_direction: unknown,
			elt: HTMLElement
		) => {
			onResize( getHeight( elt ) );
			if ( ! isResizing ) {
				setIsResizing( true );
			}
		},
		onResizeStop: (
			_event: unknown,
			_direction: unknown,
			elt: HTMLElement
		) => {
			onResizeStop( getHeight( elt ) );
			setIsResizing( false );
		},
		showHandle,
		size: scaledSize,
		__experimentalShowTooltip: true,
		__experimentalTooltipProps: {
			axis: 'y',
			position: 'bottom',
			isVisible: isResizing,
		},
	};

	return (
		<ResizableBoxPopover
			className="block-library-cover__resizable-box-popover"
			resizableBoxProps={ resizableBoxProps }
			{ ...props }
		/>
	);
}
