import { Thumbnail } from './thumbnail';
import type { FileData } from './types';

/**
 * Shows or plays a file.
 *
 * @param props
 * @param props.file The file.
 */
export function Preview( { file }: { file: FileData } ) {
	const { type, url, preview } = file;
	let content = <Thumbnail file={ file } />;
	if ( type === 'video' ) {
		content = (
			<video src={ url } poster={ preview || undefined } controls />
		);
	} else if ( type === 'audio' ) {
		content = <audio src={ url } controls />;
	} else if ( preview || type === 'image' ) {
		content = <img src={ preview || url } alt="" />;
	}
	return (
		<div className={ `admin-app__preview is-${ type }` }>{ content }</div>
	);
}
