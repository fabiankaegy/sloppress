import { Button as WCButton, Modal } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { addQueryArgs } from '@wordpress/url';
import type { ScreenData } from './screen-data';

/**
 * The button that deletes all posts in the Trash. WordPress does that on the server,
 * and comes back with a notice.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.count  The number of posts in the Trash.
 */
export function EmptyTrash( {
	screen,
	count,
}: {
	screen: ScreenData;
	count: number;
} ) {
	const [ isOpen, setIsOpen ] = useState( false );
	const [ isBusy, setIsBusy ] = useState( false );
	const close = () => setIsOpen( false );
	return (
		<>
			<WCButton
				variant="secondary"
				size="compact"
				isDestructive
				onClick={ () => setIsOpen( true ) }
			>
				{ __( 'Empty Trash' ) }
			</WCButton>
			{ isOpen && (
				<Modal
					title={ __( 'Empty Trash' ) }
					size="small"
					onRequestClose={ close }
				>
					<Stack direction="column" gap="xl">
						<Text>
							{ sprintf(
								/* translators: %s: Number of items. */
								_n(
									'Delete %s item permanently? You can’t undo this.',
									'Delete %s items permanently? You can’t undo this.',
									count
								),
								count.toLocaleString()
							) }
						</Text>
						<Stack direction="row" justify="end" gap="sm">
							<WCButton
								__next40pxDefaultSize
								variant="tertiary"
								onClick={ close }
							>
								{ __( 'Cancel' ) }
							</WCButton>
							<WCButton
								__next40pxDefaultSize
								variant="primary"
								isDestructive
								isBusy={ isBusy }
								disabled={ isBusy }
								accessibleWhenDisabled
								onClick={ () => {
									setIsBusy( true );
									window.location.assign(
										addQueryArgs( screen.bulkUrl, {
											post_status: 'trash',
											delete_all: '1',
										} )
									);
								} }
							>
								{ __( 'Delete permanently' ) }
							</WCButton>
						</Stack>
					</Stack>
				</Modal>
			) }
		</>
	);
}
