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
	const { type, url, preview, previewSize } = file;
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
				poster={ preview || undefined }
				style={ style }
				controls
			/>
		);
	} else if ( type === 'audio' ) {
		content = <audio src={ url } controls />;
	} else if ( preview || type === 'image' ) {
		content = <img src={ preview || url } style={ style } alt="" />;
	}
	return (
		<div className={ `admin-app__preview is-${ type }` }>{ content }</div>
	);
}
