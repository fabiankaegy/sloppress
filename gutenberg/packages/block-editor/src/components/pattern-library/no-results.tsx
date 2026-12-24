import { Button as WCButton } from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';

/**
 * Stands in for the list when no pattern matches, and says what can help.
 *
 * @param props
 * @param props.hiddenCount    How many patterns would match without the filters.
 * @param props.onClearFilters Shows them.
 */
export function NoResults( {
	hiddenCount,
	onClearFilters,
}: {
	hiddenCount: number;
	onClearFilters: () => void;
} ) {
	return (
		<Stack
			direction="column"
			align="center"
			gap="md"
			className="block-editor-pattern-library__empty"
		>
			<Text render={ <p /> }>{ __( 'No results found.' ) }</Text>
			<Text
				render={ <p /> }
				className="block-editor-pattern-library__hint"
			>
				{ hiddenCount > 0
					? sprintf(
							/* translators: %d: number of patterns. */
							_n(
								'The filters hide %d pattern.',
								'The filters hide %d patterns.',
								hiddenCount
							),
							hiddenCount
						)
					: __(
							'Try a category, the name of a block, or a word from the pattern.'
						) }
			</Text>
			{ hiddenCount > 0 && (
				<WCButton
					variant="secondary"
					__next40pxDefaultSize
					onClick={ onClearFilters }
				>
					{ __( 'Clear filters' ) }
				</WCButton>
			) }
		</Stack>
	);
}
