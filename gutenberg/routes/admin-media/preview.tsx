import type { CSSProperties } from 'react';
import { Thumbnail } from './thumbnail';
import type { FileData } from './types';

/**
 * Shows or plays a file.
 *
 * @param props
 * @param props.file The file.
 */
export function Preview( { file }: { file: FileData } ) {
	const { type, url, image, preview, previewSize } = file;
	const picture = preview || image;
	// The styles need the shape to know the size before the file loads.
	const style = previewSize
		? ( {
				'--width': `${ previewSize[ 0 ] }px`,
				'--ratio': previewSize[ 0 ] / previewSize[ 1 ],
			} as CSSProperties )
		: undefined;
	let content = <Thumbnail file={ file } />;
	if ( type === 'video' ) {
		content = (
			<video
				src={ url }
				poster={ picture || undefined }
				style={ style }
				controls
			/>
		);
	} else if ( type === 'audio' ) {
		content = <audio src={ url } controls />;
	} else if ( picture || type === 'image' ) {
		content = <img src={ picture || url } style={ style } alt="" />;
	}
	return (
		<div className={ `admin-app__preview is-${ type }` }>{ content }</div>
	);
}
