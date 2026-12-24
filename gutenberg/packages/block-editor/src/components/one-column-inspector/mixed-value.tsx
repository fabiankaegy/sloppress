import {
	Button as WCButton,
	ColorIndicator,
	Dropdown,
	MenuGroup,
	MenuItem,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import type { MixedValue as Value } from './selection';

/**
 * Stands for a control when the selected blocks have different values, because
 * the control could only show one of them.
 *
 * @param props
 * @param props.label
 * @param props.values
 * @param props.onChoose Gives all blocks the value of one of them.
 * @param props.onOpen   Shows the control, for another value.
 */
export default function MixedValue( {
	label,
	values,
	onChoose,
	onOpen,
}: {
	label: string;
	values: Value[];
	onChoose: ( clientId: string ) => void;
	onOpen: () => void;
} ) {
	return (
		<Dropdown
			className="block-editor-inspector-mixed"
			popoverProps={ { placement: 'bottom-start' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<WCButton
					__next40pxDefaultSize
					data-setting={ label }
					aria-haspopup="menu"
					aria-expanded={ isOpen }
					onClick={ onToggle }
				>
					<span>{ label }</span>
					<span className="block-editor-inspector-mixed__value">
						{ __( 'Mixed' ) }
					</span>
				</WCButton>
			) }
			renderContent={ ( { onClose } ) => (
				<>
					<MenuGroup label={ __( 'Use for all' ) }>
						{ values.map( ( { clientId, text, swatch } ) => (
							<MenuItem
								key={ clientId }
								onClick={ () => {
									onChoose( clientId );
									onClose();
								} }
								suffix={
									swatch && (
										<ColorIndicator colorValue={ swatch } />
									)
								}
							>
								{ text === undefined
									? __( 'Default' )
									: text || __( 'Custom' ) }
							</MenuItem>
						) ) }
					</MenuGroup>
					<MenuGroup>
						<MenuItem
							onClick={ () => {
								onOpen();
								onClose();
							} }
						>
							{ __( 'Another value' ) }
						</MenuItem>
					</MenuGroup>
				</>
			) }
		/>
	);
}
