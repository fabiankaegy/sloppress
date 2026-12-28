import { useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- admin-ui is a bundled package that depends on @wordpress/ui
	Button,
} from '@wordpress/ui';
import type { ChangeQuestionProps } from './types';
import styles from './style.module.css';

/**
 * A question that only a person can answer. The answers are the buttons, and none of them is the right one.
 *
 * @param props            The props.
 * @param props.question   The question.
 * @param props.children   What it is about.
 * @param props.answers    The answers.
 * @param props.onAnswer   Gets the answer.
 * @param props.onLater    Leaves the question for later.
 * @param props.laterLabel The text of the button for that.
 * @param props.disabled   Whether nobody can answer right now.
 */
export function ChangeQuestion( {
	question,
	children,
	answers,
	onAnswer,
	onLater,
	laterLabel = __( 'I don’t know yet' ),
	disabled,
}: ChangeQuestionProps ) {
	const id = useId();
	return (
		<div role="group" aria-labelledby={ id } className={ styles.question }>
			{ children }
			<p id={ id } className={ styles[ 'question-text' ] }>
				<bdi>{ question }</bdi>
			</p>
			<div className={ styles.answers }>
				{ answers.map( ( answer ) => (
					<Button
						key={ answer }
						size="compact"
						variant="outline"
						tone="neutral"
						disabled={ disabled }
						onClick={ () => onAnswer( answer ) }
					>
						{ answer }
					</Button>
				) ) }
				{ onLater && (
					<Button
						size="compact"
						variant="minimal"
						tone="neutral"
						disabled={ disabled }
						onClick={ onLater }
					>
						{ laterLabel }
					</Button>
				) }
			</div>
		</div>
	);
}
