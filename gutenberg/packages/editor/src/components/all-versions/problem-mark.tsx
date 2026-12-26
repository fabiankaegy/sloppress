import { Button as WCButton } from '@wordpress/components';
import { useRef } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { caution } from '@wordpress/icons';
import type { VersionProblem } from './use-layout-problems';

/**
 * Says next to the name of a version what is broken in it. A click selects the block, and another
 * one goes to the next problem.
 *
 * @param props
 * @param props.problems What is broken.
 * @param props.onSelect Called with the block.
 */
export default function ProblemMark( {
	problems,
	onSelect,
}: {
	problems: VersionProblem[];
	onSelect: ( clientId: string ) => void;
} ) {
	const nextRef = useRef( 0 );
	const messages = problems.map( ( { message } ) => message ).join( ' ' );
	return (
		<WCButton
			className="editor-all-versions__mark"
			size="small"
			icon={ caution }
			label={ sprintf(
				/* translators: %s: What is wrong. */
				__( 'To check: %s' ),
				messages
			) }
			onClick={ () => {
				const problem = problems[ nextRef.current % problems.length ];
				nextRef.current++;
				onSelect( problem.clientId );
			} }
		>
			<span>
				{ problems.length === 1
					? messages
					: sprintf(
							/* translators: %d: The number of problems. */
							_n(
								'%d thing to check',
								'%d things to check',
								problems.length
							),
							problems.length
						) }
			</span>
		</WCButton>
	);
}
