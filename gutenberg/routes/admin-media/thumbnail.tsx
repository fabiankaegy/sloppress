import { createContext, useContext } from '@wordpress/element';
import { audio, file as fileIcon, video } from '@wordpress/icons';
import { Icon } from '@wordpress/ui';
import type { FileData } from './types';

const ICONS: Record< string, typeof fileIcon > = { audio, video };

/**
 * The small image of a file. One without an image has its icon, and its name in the grid.
 *
 * @param props
 * @param props.file The file.
 */
export function Thumbnail( {
	file: { type, format, filename, image },
}: {
	file: Pick< FileData, 'type' | 'format' | 'filename' | 'image' >;
} ) {
	return (
		<span className="admin-app__thumbnail">
			{ image ? (
				<>
					<img src={ image } alt="" loading="lazy" />
					{ type !== 'image' && (
						<span className="admin-app__format">{ format }</span>
					) }
				</>
			) : (
				<span className="admin-app__file-icon">
					<Icon icon={ ICONS[ type ] ?? fileIcon } />
					<span>{ filename }</span>
				</span>
			) }
		</span>
	);
}

/** The ID of the file whose details show. */
export const OpenFile = createContext< string | undefined >( undefined );

/**
 * The image of a file in the library, which shows whether the file is open.
 *
 * @param props
 * @param props.file The file.
 */
export function LibraryThumbnail( { file }: { file: FileData } ) {
	const openId = useContext( OpenFile );
	// An upload has no ID yet.
	const isOpen = !! openId && openId === file.id;
	return (
		<span
			className="admin-app__library-image"
			data-open={ isOpen ? '' : undefined }
		>
			<Thumbnail file={ file } />
		</span>
	);
}
