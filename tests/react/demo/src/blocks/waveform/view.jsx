import { peaks } from './peaks';
import { readRecording } from './actions';
import { Waveform } from './waveform';
import './style.css';

/** This component only runs in PHP. The browser gets the bytes that it needs to draw. */
export default function View( { blockProps } ) {
	const example = Int16Array.from( { length: 3770 }, ( _, index ) => 32767 * Math.sin( index / 9 ) * Math.sin( index / 400 ) ** 2 );
	return <Waveform { ...blockProps } example={ peaks( example ) } action={ readRecording } />;
}
