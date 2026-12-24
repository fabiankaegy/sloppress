import { __ } from '@wordpress/i18n';
import { VisuallyHidden } from '@wordpress/ui';

// Shapes that patterns often have, as the height for each pixel of width.
const RATIOS = [
	0.5, 0.95, 0.35, 0.7, 0.4, 0.6, 1.1, 0.45, 0.8, 0.35, 0.65, 0.5, 0.9, 0.4,
	0.7,
];

/**
 * Cards without content, for as long as it is not known which patterns there are.
 *
 * @param props
 * @param props.minColumnWidth The narrowest that a column gets.
 */
export function PatternGridPlaceholder( {
	minColumnWidth,
}: {
	minColumnWidth: number;
} ) {
	return (
		<div className="block-editor-pattern-grid-placeholder">
			<VisuallyHidden role="status">
				{ __( 'Loading patterns…' ) }
			</VisuallyHidden>
			<div aria-hidden style={ { columnWidth: minColumnWidth } }>
				{ RATIOS.map( ( ratio, index ) => (
					<div
						key={ index }
						className="block-editor-pattern-grid-placeholder__card"
					>
						<div style={ { aspectRatio: 1 / ratio } } />
					</div>
				) ) }
			</div>
		</div>
	);
}
