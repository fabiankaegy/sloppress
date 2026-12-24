import { Button as WCButton } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { store as interfaceStore } from '@wordpress/interface';
import { Stack, Text } from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { PATTERN_POST_TYPE } from '../../store/constants';
import { modalName } from '../pattern-update';
import usePatternUpdate from '../pattern-update/use-pattern-update';

/**
 * Tells people who edit a pattern that a theme or plugin ships how its updates
 * reach the site.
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

	const hasUpdate = !! usePatternUpdate();
	const { openModal } = useDispatch( interfaceStore );

	if ( ! isFromFile ) {
		return null;
	}

	let hint: string = __(
		'This pattern comes from your theme or a plugin and updates with it. Once you save changes to it here, you decide about each update.'
	);
	if ( hasUpdate ) {
		hint = __(
			'This pattern was changed on this site, and its theme or plugin has a new version.'
		);
	} else if ( isCustomized ) {
		hint = __(
			'This pattern was changed on this site. When its theme or plugin has a new version, you can choose what to take over.'
		);
	}

	return (
		<Stack direction="column" gap="sm" align="start">
			<Text render={ <p /> } variant="body-sm">
				{ hint }
			</Text>
			{ hasUpdate && (
				<WCButton
					variant="secondary"
					size="compact"
					onClick={ () => openModal( modalName ) }
				>
					{ __( 'Review update' ) }
				</WCButton>
			) }
		</Stack>
	);
}
