import { useViewportMatch } from '@wordpress/compose';
import { useDispatch } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import {
	// eslint-disable-next-line @wordpress/use-recommended-components -- The menu around it uses this one.
	Menu,
} from '@wordpress/ui';
import { store as editorStore } from '../../store';
import { PostPreviewMenuItem } from '../post-preview-button';

/**
 * The buttons of the header that a phone has in the menu, because the name of the document needs the
 * space.
 *
 * @param props
 * @param props.forceIsDirty Whether something has changes that the editor does not know, such as a meta box.
 */
export default function PhoneMenuGroup( {
	forceIsDirty,
}: {
	forceIsDirty?: boolean;
} ) {
	const isPhone = useViewportMatch( 'mobile', '<' );
	const { setIsListViewOpened } = useDispatch( editorStore );
	if ( ! isPhone ) {
		return null;
	}
	return (
		<>
			<Menu.Group>
				<PostPreviewMenuItem forceIsAutosaveable={ forceIsDirty } />
				<Menu.Item onClick={ () => setIsListViewOpened( true ) }>
					<Menu.ItemLabel>
						{ __( 'Document Overview' ) }
					</Menu.ItemLabel>
				</Menu.Item>
			</Menu.Group>
			<Menu.Separator />
		</>
	);
}
