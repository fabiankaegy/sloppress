import { BlockContextProvider } from '@wordpress/block-editor';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { grid } from '@wordpress/icons';
import clsx from 'clsx';
import type { CSSProperties, ReactNode } from 'react';
import { store as editorStore } from '../../store';
import {
	PATTERN_POST_TYPE,
	TEMPLATE_PART_POST_TYPE,
} from '../../store/constants';
import { unlock } from '../../lock-unlock';
import Board from './board';

const VIEW = 'versions';
const NO_CONTEXT = {};

/** Adds the view to the menu with the modes of the editor. */
function useEditingView() {
	const { registerEditingView, unregisterEditingView } = unlock(
		useDispatch( editorStore )
	);
	useEffect( () => {
		registerEditingView( {
			name: VIEW,
			label: __( 'All versions' ),
			description: __( 'See each size and state at once.' ),
			icon: grid,
			isCanvas: true,
		} );
		return () => {
			unregisterEditingView( VIEW );
		};
	}, [ registerEditingView, unregisterEditingView ] );
}

function VersionsAndCanvas( { children }: { children: ReactNode } ) {
	useEditingView();
	const isActive = useSelect(
		( select ) => unlock( select( editorStore ) ).getCanvasView() === VIEW,
		[]
	);
	const [ canvas, setCanvas ] = useState< HTMLElement | null >( null );
	const [ barElement, setBarElement ] = useState< HTMLElement | null >(
		null
	);
	const [ isReady, setIsReady ] = useState( false );
	const [ zoom, setZoom ] = useState( 1 );
	const [ context, setContext ] = useState< object >( NO_CONTEXT );
	return (
		<div
			className={ clsx( 'editor-all-versions', {
				'is-active': isActive,
				'is-zoomed': zoom > 1,
			} ) }
		>
			{ isActive && <div ref={ setBarElement } /> }
			<div className="editor-all-versions__scroller">
				{ isActive && (
					<Board
						canvas={ canvas }
						barElement={ barElement }
						isReady={ isReady }
						setIsReady={ setIsReady }
						setContext={ setContext }
						zoom={ zoom }
						setZoom={ setZoom }
					/>
				) }
				<div
					ref={ setCanvas }
					className="editor-all-versions__canvas"
					style={
						{
							positionAnchor: '--active-version',
							visibility:
								isActive && ! isReady ? 'hidden' : undefined,
						} as CSSProperties
					}
				>
					<BlockContextProvider
						value={ isActive ? context : NO_CONTEXT }
					>
						{ children }
					</BlockContextProvider>
				</div>
			</div>
		</div>
	);
}

/**
 * Shows a component in each of its sizes and states at once, and lets people edit in each of
 * them.
 *
 * There is only one editor. It is on top of the version that someone clicked last, and has its
 * size and state. The others are copies, see `copy-document.ts`.
 *
 * @param props
 * @param props.children The canvas.
 */
export default function AllVersions( { children }: { children: ReactNode } ) {
	const isComponent = useSelect( ( select ) => {
		const postType = select( editorStore ).getCurrentPostType();
		return (
			postType === PATTERN_POST_TYPE ||
			postType === TEMPLATE_PART_POST_TYPE
		);
	}, [] );
	return isComponent ? (
		<VersionsAndCanvas>{ children }</VersionsAndCanvas>
	) : (
		children
	);
}
