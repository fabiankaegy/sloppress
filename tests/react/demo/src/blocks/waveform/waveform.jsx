'use client';

import { useActionState } from 'react';
import { __, sprintf } from '@wordpress/i18n';

/** Draws the bytes from the server, first those of an example and then those of a file. */
export function Waveform( { example, action, ...props } ) {
	const [ { name, seconds, levels = example, error }, send, isPending ] = useActionState( action, {} );
	return (
		<figure { ...props } aria-busy={ isPending }>
			<svg viewBox={ `0 0 ${ levels.length * 4 } 64` } role="img" aria-label={ __( 'Waveform' ) }>
				{ Array.from( levels, ( level, index ) => {
					const height = 2 + ( level * 60 ) / 255;
					return <rect key={ index } x={ index * 4 + 0.5 } y={ 32 - height / 2 } width="3" height={ height } rx="1.5" />;
				} ) }
			</svg>
			<figcaption>
				<span>{ name ? sprintf( __( '%1$s, %2$s seconds' ), name, seconds.toFixed( 1 ) ) : __( 'An example' ) }</span>
				<form action={ send }>
					<label>
						{ isPending ? __( 'Reading…' ) : __( 'Choose a WAV file' ) }
						<input type="file" name="recording" accept="audio/wav" disabled={ isPending } onChange={ ( event ) => event.target.form.requestSubmit() } />
					</label>
				</form>
			</figcaption>
			{ error && <p role="alert">{ error }</p> }
		</figure>
	);
}
