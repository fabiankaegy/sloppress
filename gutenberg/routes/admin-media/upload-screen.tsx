'use client';

import { Button as WCButton, DropZone } from '@wordpress/components';
import { useMemo, useRef } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { upload as uploadIcon } from '@wordpress/icons';
import {
	AdminScreen,
	invalidateScreens,
	useAdminScreen,
} from '@wordpress/routes-admin-app';
import { Icon, Text } from '@wordpress/ui';
import { ServerHtml } from '../admin-screen/server-html';
import type { Screen } from '../admin-screen/types';
import { useForms } from '../admin-screen/use-forms';
import { useFileInput } from './file-input';
import type { UploadForm } from './types';
import { UploadList } from './upload-list';
import { useUploads } from './use-uploads';
/* eslint-disable-next-line @wordpress/no-non-module-stylesheet-imports -- `tools/slopfork/react/` makes one stylesheet for the app. */
import './style.css';

/**
 * The screen that uploads files.
 *
 * @param props
 * @param props.screen The data of the screen.
 * @param props.media  The settings.
 */
export function UploadScreen( {
	screen,
	media: { upload: settings },
}: {
	screen: Screen;
	media: UploadForm;
} ) {
	const admin = useAdminScreen(
		useMemo(
			() => ( {
				...screen,
				description: {
					text: __(
						'Files that you upload go to the media library, where you can use them in all posts and pages.'
					),
					link: null,
				},
				links: [
					{ label: __( 'Go to the library' ), url: 'upload.php' },
				],
			} ),
			[ screen ]
		)
	);
	const ref = useRef< HTMLDivElement >( null );
	useForms( ref, screen, admin );
	const { uploads, upload, retry, dismiss } = useUploads(
		settings,
		invalidateScreens
	);
	const { openFiles, fileInput } = useFileInput( upload );

	return (
		<AdminScreen admin={ admin }>
			<div ref={ ref } className="admin-app__content is-page">
				<div className="admin-app__upload">
					{ settings && (
						<div
							className="admin-app__drop-area"
							data-compact={ uploads.length ? '' : undefined }
						>
							<Icon icon={ uploadIcon } size={ 32 } />
							<Text variant="heading-lg" render={ <h2 /> }>
								{ __( 'Drop files to upload' ) }
							</Text>
							<Text className="admin-app__hint">
								{ __( 'or' ) }
							</Text>
							<WCButton
								__next40pxDefaultSize
								variant="primary"
								onClick={ openFiles }
							>
								{ __( 'Select files' ) }
							</WCButton>
							{ fileInput }
							<Text className="admin-app__hint">
								{ sprintf(
									/* translators: %s: Maximum size of a file, such as "2 MB". */
									__( 'Maximum upload file size: %s.' ),
									settings.maxSizeText
								) }
							</Text>
						</div>
					) }
					{ screen.html.trim() && (
						<ServerHtml html={ screen.html } />
					) }
					<UploadList
						uploads={ uploads }
						hasTitle
						onRetry={ retry }
						onDismiss={ dismiss }
						onMessage={ admin.showMessage }
					/>
				</div>
				{ settings && <DropZone onFilesDrop={ upload } /> }
			</div>
		</AdminScreen>
	);
}
