import { createInterpolateElement } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import type { WidgetProps } from '../types';

const RADIUS = 34;
const LENGTH = 2 * Math.PI * RADIUS;

interface Counts {
	good: number;
	recommended: number;
	critical: number;
}

/**
 * Returns the score of the Site Health screen, from 0 to 100.
 *
 * @param counts             The number of checks by their result.
 * @param counts.good
 * @param counts.recommended
 * @param counts.critical
 */
export function getScore( { good, recommended, critical }: Counts ) {
	const total = good + recommended + critical * 1.5;
	const failed = recommended * 0.5 + critical * 1.5;
	return total ? 100 - Math.ceil( ( failed / total ) * 100 ) : 0;
}

function getText( { recommended, critical }: Counts ) {
	if ( critical ) {
		return critical === 1
			? __(
					'Your site has a critical issue that should be addressed as soon as possible to improve its performance and security.'
				)
			: __(
					'Your site has critical issues that should be addressed as soon as possible to improve its performance and security.'
				);
	}
	if ( recommended ) {
		return recommended === 1
			? __(
					'Your site’s health is looking good, but there is still one thing you can do to improve its performance and security.'
				)
			: __(
					'Your site’s health is looking good, but there are still some things you can do to improve its performance and security.'
				);
	}
	return __(
		'Great job! Your site currently passes all site health checks.'
	);
}

export function SiteHealth( { data, dashboard }: WidgetProps< Counts > ) {
	const url = `${ dashboard.adminUrl }site-health.php`;
	const issues = data.recommended + data.critical;
	if ( ! issues && ! data.good ) {
		return (
			<p>
				{ createInterpolateElement(
					sprintf(
						/* translators: %s: URL to Site Health screen. */
						__(
							'Site health checks will automatically run periodically to gather information about your site. You can also <a href="%s">visit the Site Health screen</a> to gather information about your site now.'
						),
						''
					).replace( ' href=""', '' ),
					// eslint-disable-next-line jsx-a11y/anchor-has-content -- The text has it.
					{ a: <a href={ url } /> }
				) }
			</p>
		);
	}

	const score = getScore( data );
	const isGood = score >= 80 && ! data.critical;
	return (
		<div
			className={ `admin-app__health ${ isGood ? 'is-good' : 'is-bad' }` }
		>
			<div className="admin-app__health-score">
				<svg viewBox="0 0 80 80" aria-hidden="true">
					<circle cx="40" cy="40" r={ RADIUS } />
					<circle
						cx="40"
						cy="40"
						r={ RADIUS }
						strokeDasharray={ LENGTH }
						strokeDashoffset={ LENGTH * ( 1 - score / 100 ) }
					/>
				</svg>
				<strong>
					{ isGood ? __( 'Good' ) : __( 'Should be improved' ) }
				</strong>
			</div>
			<div>
				<p>{ getText( data ) }</p>
				{ issues > 0 && (
					<p>
						<a href={ url }>
							{ sprintf(
								/* translators: %d: Number of issues. */
								_n(
									'Take a look at %d item',
									'Take a look at %d items',
									issues
								),
								issues
							) }
						</a>
					</p>
				) }
			</div>
		</div>
	);
}
