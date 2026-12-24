/** Renders the cases of a form with React. */

import fs from 'node:fs';
import { renderToString } from 'react-dom/server';

const { default: cases } = await import( process.argv[ 2 ] );
for ( const [ name, make ] of Object.entries( cases ) ) {
	fs.writeSync( 1, JSON.stringify( { name, html: renderToString( make() ) } ) + '\n' );
}
process.exit( 0 );
