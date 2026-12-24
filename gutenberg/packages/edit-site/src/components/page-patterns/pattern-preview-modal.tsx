import { privateApis as blockEditorPrivateApis } from '@wordpress/block-editor';
import { Button as WCButton, Modal } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useContext, useMemo } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { unlock } from '../../lock-unlock';
import useDefaultPatternCategories from '../sidebar-navigation-screen-patterns/use-default-pattern-categories';
import {
	PatternOptionsContext,
	useFavorite,
	usePatternOfItem,
} from './pattern-options';
import type { PatternItem } from './types';

const { PatternPreview } = unlock( blockEditorPrivateApis );

/**
 * A closer look at a pattern of the list.
 *
 * @param props
 * @param props.item    The item of the list.
 * @param props.onEdit  Opens the pattern in the editor, if it can be edited.
 * @param props.onClose Closes the modal.
 */
export default function PatternPreviewModal( {
	item,
	onEdit,
	onClose,
}: {
	item: PatternItem;
	onEdit?: () => void;
	onClose: () => void;
} ) {
	const { options, onChangeOptions } = useContext( PatternOptionsContext );
	const itemPattern = usePatternOfItem( item );
	const defaultCategories = useDefaultPatternCategories();
	const userCategories = useSelect(
		( select ) => select( coreStore ).getUserPatternCategories(),
		[]
	);
	// User patterns have the IDs of their categories.
	const pattern = useMemo(
		() => ( {
			...itemPattern,
			categories:
				itemPattern.categories ??
				userCategories
					.filter( ( { id } ) =>
						item.wp_pattern_category?.includes( id )
					)
					.map( ( { name } ) => name ),
		} ),
		[ itemPattern, item, userCategories ]
	);
	const { isFavorite, onToggle } = useFavorite( pattern.name );
	return (
		<Modal
			className="edit-site-page-patterns__preview"
			title={ __( 'Preview' ) }
			isFullScreen
			onRequestClose={ onClose }
		>
			<PatternPreview
				pattern={ pattern }
				categories={ [ ...defaultCategories, ...userCategories ] }
				options={ options[ pattern.name ] }
				onChangeOptions={ onChangeOptions }
				isFavorite={ isFavorite }
				onToggleFavorite={ onToggle }
			>
				{ onEdit && (
					<WCButton
						variant="primary"
						__next40pxDefaultSize
						onClick={ onEdit }
					>
						{ __( 'Edit' ) }
					</WCButton>
				) }
			</PatternPreview>
		</Modal>
	);
}
