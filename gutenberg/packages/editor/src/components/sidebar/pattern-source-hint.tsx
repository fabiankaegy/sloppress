import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { PATTERN_POST_TYPE } from '../../store/constants';

/**
 * Tells people who edit a pattern that a theme or plugin ships whether its
 * updates still reach the site.
 *
 * @return The rendered hint, or nothing for other posts and patterns.
 */
export default function PatternSourceHint() {
	const { isFromFile, isCustomized } = useSelect( ( select ) => {
		const { getCurrentPostType, getCurrentPostAttribute } =
			select( editorStore );
		return {
			isFromFile:
				getCurrentPostType() === PATTERN_POST_TYPE &&
				!! getCurrentPostAttribute( 'has_theme_file' ),
			isCustomized: getCurrentPostAttribute( 'source' ) === 'custom',
		};
	}, [] );

	if ( ! isFromFile ) {
		return null;
	}

	return (
		<Text render={ <p /> } variant="body-sm">
			{ isCustomized
				? __(
						'This pattern was changed on this site, so updates from its theme or plugin no longer apply. Reset it to use the original again.'
					)
				: __(
						'This pattern comes from your theme or a plugin. Once you save changes to it here, their updates no longer apply.'
					) }
		</Text>
	);
}
