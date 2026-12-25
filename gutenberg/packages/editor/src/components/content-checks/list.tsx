import { store as blockEditorStore } from '@wordpress/block-editor';
import { Button as WCButton, PanelBody } from '@wordpress/components';
import { useDispatch } from '@wordpress/data';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { chevronDown, chevronUp } from '@wordpress/icons';
import { Stack } from '@wordpress/ui';
import PluginCanvasMark from '../plugin-canvas-mark';
import ProblemControls from './problem';
import useContentProblems from './use-content-problems';

/**
 * Lists all problems of the content, for the panel before publishing. One that
 * is open shows its block and the ways to fix it.
 */
export default function ContentCheckList() {
	const problems = useContentProblems();
	const [ openKey, setOpenKey ] = useState< string >();
	const [ hadProblems, setHadProblems ] = useState( false );
	if ( problems.length && ! hadProblems ) {
		setHadProblems( true );
	}
	const { selectBlock } = useDispatch( blockEditorStore );
	const ref = useRef< HTMLDivElement >( null );

	// The button with the focus goes away with its problem.
	useEffect( () => {
		const { activeElement, body } = ref.current?.ownerDocument ?? {};
		if ( ref.current && activeElement === body ) {
			(
				ref.current.querySelector< HTMLElement >( 'button' ) ??
				ref.current
			).focus();
		}
	}, [ problems.length ] );

	if ( ! hadProblems ) {
		return null;
	}

	const toggle = ( key: string, clientId: string ) => {
		setOpenKey( key === openKey ? undefined : key );
		// Shows the block, and leaves the focus here.
		selectBlock( clientId, null );
	};

	return (
		<PanelBody
			title={
				problems.length
					? sprintf(
							/* translators: %d: The number of problems in the content. */
							_n(
								'%d thing to check',
								'%d things to check',
								problems.length
							),
							problems.length
						)
					: __( 'Nothing left to check' )
			}
		>
			<div ref={ ref } tabIndex={ -1 }>
				{ ! problems.length && __( 'You fixed everything.' ) }
				<ul className="editor-content-checks__list">
					{ problems.map( ( problem ) => {
						const { clientId, key, message } = problem;
						const isOpen = key === openKey;
						return (
							<li key={ key }>
								<PluginCanvasMark
									clientId={ clientId }
									intent="medium"
									isActive={ isOpen }
									label={ message }
									onClick={ () => toggle( key, clientId ) }
									range={ problem.range }
									text={ problem.text }
								/>
								<WCButton
									__next40pxDefaultSize
									aria-expanded={ isOpen }
									icon={ isOpen ? chevronUp : chevronDown }
									iconPosition="right"
									onClick={ () => toggle( key, clientId ) }
								>
									{ message }
								</WCButton>
								{ isOpen && (
									<Stack
										className="editor-content-checks__controls"
										direction="column"
										gap="md"
									>
										<ProblemControls problem={ problem } />
									</Stack>
								) }
							</li>
						);
					} ) }
				</ul>
			</div>
		</PanelBody>
	);
}
