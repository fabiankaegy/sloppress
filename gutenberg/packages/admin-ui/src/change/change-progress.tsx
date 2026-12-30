import { __, sprintf } from '@wordpress/i18n';
import { Progress } from '@wordpress/ui';
import type { ChangeProgressProps } from './types';
import styles from './style.module.css';

/**
 * How far a change of many things is.
 *
 * @param props         The props.
 * @param props.label   What is being done.
 * @param props.done    How many are done.
 * @param props.total   How many there are.
 * @param props.details What else to know.
 */
export function ChangeProgress( {
	label,
	done,
	total,
	details,
}: ChangeProgressProps ) {
	const numbers =
		total === null
			? ''
			: sprintf(
					/* translators: 1: Number of things that are done. 2: Number of all things. */
					__( '%1$s of %2$s' ),
					done.toLocaleString(),
					total.toLocaleString()
				);
	return (
		<Progress.Root
			className={ styles.progress }
			value={ total === null ? null : done }
			max={ total ?? undefined }
			aria-label={ label }
			getAriaValueText={ () => numbers || __( 'In progress' ) }
		>
			<Progress.Track>
				<Progress.Indicator />
			</Progress.Track>
			{ ( numbers || details ) && (
				<span className={ styles.small }>
					<bdi>
						{ [ numbers, details ].filter( Boolean ).join( ' · ' ) }
					</bdi>
				</span>
			) }
		</Progress.Root>
	);
}
