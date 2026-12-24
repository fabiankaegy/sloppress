import { Button as WCButton } from '@wordpress/components';
import { __, sprintf } from '@wordpress/i18n';
import { closeSmall, copy, pencil, rotateRight } from '@wordpress/icons';
import { Progress, Text } from '@wordpress/ui';
import { copyText } from './copy-text';
import { Thumbnail } from './thumbnail';
import type { Upload } from './use-uploads';

interface Props {
	/** Sends a file again. */
	onRetry: ( upload: Upload ) => void;
	/** Cancels an upload, or hides it. */
	onDismiss: ( upload: Upload ) => void;
	/** Shows a message. */
	onMessage: ( text: string ) => void;
}

function UploadItem( {
	upload,
	onRetry,
	onDismiss,
	onMessage,
}: Props & { upload: Upload } ) {
	const { file, progress, problem, canRetry, attachment } = upload;
	const { type, sizes, url, title, filename, editLink } = attachment ?? {};
	const image =
		type === 'image' ? ( sizes?.thumbnail?.url ?? url ?? '' ) : '';
	return (
		<li className={ problem ? 'is-problem' : undefined }>
			<span className="admin-app__upload-image">
				<Thumbnail
					file={ {
						type: file.type.split( '/' )[ 0 ],
						filename: file.name,
						format: '',
						image,
					} }
				/>
			</span>
			<span className="admin-app__title">
				{ editLink ? (
					<a href={ editLink } dir="auto">
						{ title || filename }
					</a>
				) : (
					<span dir="auto">{ file.name }</span>
				) }
				{ attachment && (
					<span className="admin-app__title-detail">
						{ filename }
					</span>
				) }
				{ problem && <span role="alert">{ problem }</span> }
				{ ! attachment && ! problem && (
					<Progress.Root
						// The server makes the smaller versions of an image after it has it.
						value={ progress < 100 ? progress : null }
						aria-label={ sprintf(
							/* translators: %s: Name of a file. */
							__( 'Uploading %s' ),
							file.name
						) }
					>
						<Progress.Track>
							<Progress.Indicator />
						</Progress.Track>
					</Progress.Root>
				) }
			</span>
			{ url && (
				<WCButton
					size="compact"
					icon={ copy }
					label={ __( 'Copy URL' ) }
					onClick={ async () => {
						await copyText( url );
						onMessage( __( 'File URL copied.' ) );
					} }
				/>
			) }
			{ editLink && (
				<WCButton
					variant="secondary"
					size="compact"
					icon={ pencil }
					href={ editLink }
				>
					{ __( 'Edit' ) }
				</WCButton>
			) }
			{ canRetry && (
				<WCButton
					size="compact"
					icon={ rotateRight }
					label={ __( 'Try again' ) }
					onClick={ () => onRetry( upload ) }
				/>
			) }
			{ ! attachment && (
				<WCButton
					size="compact"
					icon={ closeSmall }
					label={ problem ? __( 'Dismiss' ) : __( 'Cancel upload' ) }
					onClick={ () => onDismiss( upload ) }
				/>
			) }
		</li>
	);
}

/**
 * Says how many uploads are done, are still running, and went wrong.
 *
 * @param uploads The uploads.
 */
function getSummary( uploads: Upload[] ): string {
	const failed = uploads.filter( ( { problem } ) => problem ).length;
	const done = uploads.filter( ( { attachment } ) => attachment ).length;
	const active = uploads.length - failed - done;
	return [
		/* translators: %d: Number of files. */
		done && sprintf( __( '%d uploaded' ), done ),
		/* translators: %d: Number of files. */
		active && sprintf( __( '%d uploading' ), active ),
		/* translators: %d: Number of files. */
		failed && sprintf( __( '%d failed' ), failed ),
	]
		.filter( Boolean )
		.join( ' · ' );
}

/**
 * Shows how far uploads are, and what went wrong.
 *
 * @param props
 * @param props.uploads   The uploads.
 * @param props.hasTitle  Whether to show a title and a summary.
 * @param props.onRetry   Sends a file again.
 * @param props.onDismiss Cancels an upload, or hides it.
 * @param props.onMessage Shows a message.
 */
export function UploadList( {
	uploads,
	hasTitle,
	...props
}: Props & {
	uploads: Upload[];
	hasTitle?: boolean;
} ) {
	return uploads.length ? (
		<section className="admin-app__uploads" aria-label={ __( 'Uploads' ) }>
			{ hasTitle && (
				<header>
					<Text variant="heading-lg" render={ <h2 /> }>
						{ __( 'Uploads' ) }
					</Text>
					<Text className="admin-app__hint" aria-live="polite">
						{ getSummary( uploads ) }
					</Text>
				</header>
			) }
			<ul>
				{ uploads.map( ( upload ) => (
					<UploadItem
						key={ upload.id }
						upload={ upload }
						{ ...props }
					/>
				) ) }
			</ul>
		</section>
	) : null;
}
