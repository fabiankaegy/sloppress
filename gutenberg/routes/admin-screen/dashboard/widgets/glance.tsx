import { RawHTML } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { formatNumber } from '../format';
import type { CommentCounts, GlanceData, WidgetProps } from '../types';
import { Figures } from './figures';

/**
 * What is on the site.
 *
 * @param props
 * @param props.data   The numbers.
 * @param props.counts The number of comments, which can change while the dashboard is open.
 */
export function Glance( {
	data,
	counts = data.comments,
}: WidgetProps< GlanceData > & {
	counts?: Pick< CommentCounts, 'approved' | 'moderated' > | null;
} ) {
	const { items, comments, extra, version, privacy } = data;
	return (
		<>
			<Figures
				items={ [
					...items,
					...( comments && counts
						? [
								{
									label:
										counts.approved === 1
											? __( 'Comment' )
											: __( 'Comments' ),
									count: counts.approved,
									href: 'edit-comments.php',
								},
							]
						: [] ),
				] }
			/>
			{ !! ( comments && counts?.moderated ) && (
				<p>
					<a href="edit-comments.php?comment_status=moderated">
						{ sprintf(
							/* translators: %s: Number of comments. */
							_n(
								'%s Comment in moderation',
								'%s Comments in moderation',
								counts.moderated
							),
							formatNumber( counts.moderated )
						) }
					</a>
				</p>
			) }
			{ extra.length > 0 && (
				<ul className="admin-app__glance-extra">
					{ extra.map( ( html ) => (
						<li
							key={ html }
							dangerouslySetInnerHTML={ { __html: html } }
						/>
					) ) }
				</ul>
			) }
			<RawHTML className="admin-app__glance-version">{ version }</RawHTML>
			{ privacy && (
				<p>
					<a
						href="options-reading.php"
						title={ privacy.title || undefined }
					>
						{ privacy.text || __( 'Search engines discouraged' ) }
					</a>
				</p>
			) }
		</>
	);
}
