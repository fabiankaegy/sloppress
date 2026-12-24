import { ToolbarButton } from '@wordpress/components';
import { useCallback, useLayoutEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { DOWN } from '@wordpress/keycodes';
import { getLayoutGroups } from './groups';
import { SearchableMenu } from './menu';
import type { Item, Store } from './menu';

/**
 * One button for everything that decides how a block arranges itself and the
 * blocks inside.
 *
 * @param props
 * @param props.entries The controls for that.
 * @param props.store   The controls of the toolbar.
 */
export default function LayoutButton( {
	entries,
	store,
}: {
	entries: Item[];
	store: Store;
} ) {
	const [ button, setButton ] = useState< HTMLButtonElement | null >( null );
	const [ isOpen, setIsOpen ] = useState( false );
	const close = useCallback( () => setIsOpen( false ), [] );

	useLayoutEffect( () => {
		if ( ! isOpen ) {
			return;
		}
		store.setIsOpen( true );
		return () => store.setIsOpen( false );
	}, [ isOpen, store ] );

	return (
		<>
			<ToolbarButton
				ref={ setButton }
				className="block-editor-simple-block-toolbar__has-chevron"
				aria-haspopup="menu"
				aria-expanded={ isOpen }
				onClick={ () => setIsOpen( ! isOpen ) }
				onKeyDown={ ( event: React.KeyboardEvent ) => {
					if ( ! isOpen && event.keyCode === DOWN ) {
						event.preventDefault();
						setIsOpen( true );
					}
				} }
			>
				{ __( 'Layout' ) }
			</ToolbarButton>
			{ isOpen && (
				<SearchableMenu
					label={ __( 'Layout' ) }
					anchor={ button }
					onClose={ close }
					groups={ getLayoutGroups( entries ) }
				/>
			) }
		</>
	);
}
