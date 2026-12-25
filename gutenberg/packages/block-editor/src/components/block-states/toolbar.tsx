import {
	MenuGroup,
	MenuItemsChoice,
	ToolbarDropdownMenu,
	ToolbarGroup,
} from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { useStyleOverride } from '../../hooks/utils';
import useDesignedState from './use-designed-state';

/**
 * The state that someone designs, next to the block. It is always in view, also when the
 * sidebar is closed, so nobody forgets that a state shows.
 *
 * @param props          Component props.
 * @param props.clientId The selected block.
 */
export default function BlockStatesToolbar( {
	clientId,
}: {
	clientId: string;
} ) {
	const { designed, states, show } = useDesignedState( clientId );
	// The block gets as narrow as the space, so that people see what they design.
	useStyleOverride( {
		css:
			designed && 'maxWidth' in designed && designed.maxWidth
				? `[data-block="${ designed.ownerId }"] { max-width: ${ designed.maxWidth }px !important; }`
				: undefined,
	} );
	if ( ! designed ) {
		return null;
	}

	return (
		<ToolbarGroup className="block-editor-block-states__toolbar">
			<ToolbarDropdownMenu
				icon={ null }
				text={ designed.label }
				label={ sprintf(
					/* translators: %s: Name of the state that shows, for example "Open". */
					__( 'State: %s' ),
					designed.label
				) }
				popoverProps={ { placement: 'bottom-start' } }
			>
				{ ( { onClose } ) => (
					<MenuGroup label={ __( 'State' ) }>
						<MenuItemsChoice
							value={ designed.name }
							choices={ [
								{ value: 'default', label: __( 'Default' ) },
								...states.map( ( { name, label } ) => ( {
									value: name,
									label,
								} ) ),
							] }
							onSelect={ ( value ) => {
								show( value );
								onClose();
							} }
						/>
					</MenuGroup>
				) }
			</ToolbarDropdownMenu>
		</ToolbarGroup>
	);
}
