import { store as blockEditorStore } from '@wordpress/block-editor';
import { AsyncModeProvider, useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useRef } from '@wordpress/element';
import { Stack } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { unlock } from '../../lock-unlock';
import PluginCanvasMark from '../plugin-canvas-mark';
import ProblemControls from './problem';
import useContentProblems from './use-content-problems';

function Marks() {
	const problems = useContentProblems();
	const quiet = useSelect(
		( select ) => {
			const {
				hasSelectedInnerBlock,
				isBlockMultiSelected,
				isBlockSelected,
			} = select( blockEditorStore );
			return problems
				.filter(
					( { clientId } ) =>
						isBlockSelected( clientId ) ||
						isBlockMultiSelected( clientId ) ||
						hasSelectedInnerBlock( clientId, true )
				)
				.map( ( { key } ) => key );
		},
		[ problems ]
	);
	const { selectBlock } = useDispatch( blockEditorStore );

	// The mark with the focus goes away with its problem, so the block gets the focus.
	const changedRef = useRef< { key: string; clientId: string } >( undefined );
	useEffect( () => {
		const { key, clientId } = changedRef.current ?? {};
		if ( clientId && ! problems.some( ( item ) => item.key === key ) ) {
			changedRef.current = undefined;
			selectBlock( clientId );
		}
	}, [ problems, selectBlock ] );

	return problems
		.filter( ( { key } ) => ! quiet.includes( key ) )
		.map( ( problem ) => (
			<PluginCanvasMark
				key={ problem.key }
				clientId={ problem.clientId }
				intent="medium"
				label={ problem.message }
				range={ problem.range }
				text={ problem.text }
			>
				<Stack
					className="editor-content-checks__popover"
					direction="column"
					gap="lg"
				>
					<div>{ problem.message }</div>
					<ProblemControls
						problem={ problem }
						onChange={ () => ( changedRef.current = problem ) }
					/>
				</Stack>
			</PluginCanvasMark>
		) );
}

/**
 * Marks the blocks that have a problem, except the ones that someone works on.
 * It waits until the browser has nothing else to do.
 */
export default function ContentCheckMarks() {
	const isHidden = useSelect( ( select ) => {
		const { isPublishSidebarOpened, isPostContentLocked } = unlock(
			select( editorStore )
		);
		// The list before publishing has marks of its own.
		return isPublishSidebarOpened() || isPostContentLocked();
	}, [] );
	return (
		! isHidden && (
			<AsyncModeProvider value>
				<Marks />
			</AsyncModeProvider>
		)
	);
}
