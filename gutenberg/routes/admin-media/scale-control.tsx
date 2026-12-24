import {
	Button as WCButton,
	Dropdown,
	__experimentalNumberControl as NumberControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';

interface Size {
	width: number;
	height: number;
}

/**
 * Makes an image smaller.
 *
 * @param props
 * @param props.width      Its width.
 * @param props.height     Its height.
 * @param props.isDisabled Whether it can not be used now.
 * @param props.onScale    Gets the new size.
 */
export function ScaleControl( {
	width,
	height,
	isDisabled,
	onScale,
}: Size & {
	isDisabled: boolean;
	onScale: ( size: Size ) => void;
} ) {
	const [ size, setSize ] = useState< Size >( { width, height } );
	const canScale =
		size.width > 0 &&
		size.height > 0 &&
		size.width < width &&
		size.height < height;
	return (
		<Dropdown
			popoverProps={ { placement: 'top' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<WCButton
					size="compact"
					variant="tertiary"
					aria-expanded={ isOpen }
					disabled={ isDisabled }
					accessibleWhenDisabled
					onClick={ onToggle }
				>
					{ __( 'Scale' ) }
				</WCButton>
			) }
			renderContent={ ( { onClose } ) => (
				<form
					className="admin-app__image-scale"
					onSubmit={ ( event ) => {
						event.preventDefault();
						if ( canScale ) {
							onClose();
							onScale( size );
						}
					} }
				>
					<Text>
						{ sprintf(
							/* translators: 1: Width in pixels, 2: Height in pixels. */
							__(
								'The image is %1$d × %2$d px. It can be made smaller, but not larger.'
							),
							width,
							height
						) }
					</Text>
					<div>
						<NumberControl
							label={ __( 'Width' ) }
							min={ 1 }
							max={ width }
							value={ size.width }
							onChange={ ( value ) => {
								const next = Number( value ) || 0;
								setSize( {
									width: next,
									height: Math.round(
										( next * height ) / width
									),
								} );
							} }
						/>
						<NumberControl
							label={ __( 'Height' ) }
							min={ 1 }
							max={ height }
							value={ size.height }
							onChange={ ( value ) => {
								const next = Number( value ) || 0;
								setSize( {
									width: Math.round(
										( next * width ) / height
									),
									height: next,
								} );
							} }
						/>
					</div>
					<WCButton
						__next40pxDefaultSize
						variant="primary"
						type="submit"
						disabled={ ! canScale }
						accessibleWhenDisabled
					>
						{ __( 'Scale image' ) }
					</WCButton>
				</form>
			) }
		/>
	);
}
