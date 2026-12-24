import { Button as WCButton } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';

/**
 * Stands in for the list when no pattern matches, and says what can help.
 *
 * @param props
 * @param props.onClearFilters Set when filters may hide what someone looks for.
 */
export function NoResults( {
	onClearFilters,
}: {
	onClearFilters?: () => void;
} ) {
	return (
		<Stack
			direction="column"
			align="center"
			gap="md"
			className="block-editor-pattern-library__empty"
		>
			<Text render={ <p /> }>{ __( 'No results found.' ) }</Text>
			{ onClearFilters ? (
				<WCButton
					variant="secondary"
					__next40pxDefaultSize
					onClick={ onClearFilters }
				>
					{ __( 'Clear filters' ) }
				</WCButton>
			) : (
				<Text
					render={ <p /> }
					className="block-editor-pattern-library__hint"
				>
					{ __(
						'Try a category, the name of a block, or a word from the pattern.'
					) }
				</Text>
			) }
		</Stack>
	);
}
