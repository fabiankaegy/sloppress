import { __ } from '@wordpress/i18n';
import type { ChangeBarProps } from './types';
import styles from './style.module.css';

/**
 * The decision about the change that is open. It has one place, no matter where on the page the change is.
 *
 * @param props          The props.
 * @param props.title    What it is, or the question.
 * @param props.details  The state, who and when.
 * @param props.children The buttons.
 */
export function ChangeBar( { title, details, children }: ChangeBarProps ) {
	return (
		<div
			className={ styles.bar }
			role="group"
			aria-label={ __( 'What to do with this change' ) }
		>
			<div className={ styles[ 'bar-text' ] }>
				<span className={ styles[ 'bar-title' ] }>
					<bdi>{ title }</bdi>
				</span>
				{ details && (
					<span className={ styles.small }>{ details }</span>
				) }
			</div>
			{ children && (
				<div className={ styles[ 'bar-actions' ] }>{ children }</div>
			) }
		</div>
	);
}
