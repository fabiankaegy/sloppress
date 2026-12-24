import { Button as WCButton } from '@wordpress/components';
import {
	useFocusOnMount,
	useFocusReturn,
	useMergeRefs,
} from '@wordpress/compose';
import { createPortal, useId } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { close } from '@wordpress/icons';
import { Text } from '@wordpress/ui';
import styles from './style.module.css';

/**
 * A second sheet next to the one of the screen, or over it on a phone.
 *
 * @param props
 * @param props.title    The title.
 * @param props.onClose  Called when the user closes it.
 * @param props.children What is in it.
 */
export function SidePanel( {
	title,
	onClose,
	children,
}: {
	title: string;
	onClose: () => void;
	children: React.ReactNode;
} ) {
	const id = useId();
	const ref = useMergeRefs( [ useFocusOnMount( true ), useFocusReturn() ] );
	const container = document.querySelector( '.boot-side-panels' );
	return (
		container &&
		createPortal(
			// Escape closes it, like a dialog.
			// eslint-disable-next-line jsx-a11y/no-noninteractive-element-interactions
			<section
				ref={ ref }
				tabIndex={ -1 }
				className={ styles[ 'side-panel' ] }
				aria-labelledby={ id }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Escape' && ! event.defaultPrevented ) {
						onClose();
					}
				} }
			>
				<header className={ styles[ 'side-panel-header' ] }>
					<Text
						id={ id }
						variant="heading-md"
						render={ <h2 /> }
						className={ styles[ 'side-panel-title' ] }
					>
						{ title }
					</Text>
					<WCButton
						size="compact"
						icon={ close }
						label={ __( 'Close' ) }
						onClick={ onClose }
					/>
				</header>
				{ children }
			</section>,
			container
		)
	);
}
