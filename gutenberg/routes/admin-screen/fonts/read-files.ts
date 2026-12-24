import { __, sprintf } from '@wordpress/i18n';
import { RequestError } from '@wordpress/routes-admin-app';
import { Font } from '../../../packages/global-styles-ui/src/font-library/lib/lib-font.browser';
import type { FontEvent } from '../../../packages/global-styles-ui/src/font-library/lib/lib-font.browser';
import getUnclampedWeight from '../../../packages/global-styles-ui/src/font-library/utils/get-unclamped-weight';
import makeFamiliesFromFaces from '../../../packages/global-styles-ui/src/font-library/utils/make-families-from-faces';
import type { NewFace, NewFont } from './install';

/**
 * Reads which font and which style a file has. These are the rules of the font library in the
 * editor, `upload-fonts.tsx` in `@wordpress/global-styles-ui`.
 *
 * @param file The file.
 */
async function readFile( file: File ): Promise< NewFace > {
	const reader = new Font( 'Uploaded Font' );
	const loaded = new Promise< FontEvent >( ( resolve ) => {
		reader.onload = resolve;
	} );
	let font: FontEvent[ 'detail' ][ 'font' ];
	try {
		await reader.fromDataBuffer( await file.arrayBuffer(), file.name );
		( { font } = ( await loaded ).detail );
	} catch {
		throw new RequestError(
			sprintf(
				/* translators: %s: Name of a file. */
				__( '“%s” is not a font.' ),
				file.name
			)
		);
	}
	const { name, fvar, 'OS/2': os2 } = font.opentype.tables;
	const fontFamily = name?.get( 16 ) || name?.get( 1 );
	if ( ! fontFamily ) {
		throw new RequestError(
			sprintf(
				/* translators: %s: Name of a file. */
				__(
					'“%s” does not say the name of its font. Try the version from the official source of the font.'
				),
				file.name
			)
		);
	}
	const subfamily = name?.get( 2 ) || '';
	const axis = fvar?.axes.find( ( { tag } ) => tag === 'wght' );
	const weight =
		getUnclampedWeight(
			name?.get( 17 ) || subfamily,
			os2?.usWeightClass
		) ??
		( os2?.usWeightClass || 400 );
	return {
		fontFamily,
		fontStyle: /italic/i.test( subfamily ) ? 'italic' : 'normal',
		fontWeight: axis
			? `${ axis.minValue } ${ axis.maxValue }`
			: String( weight ),
		files: [ file ],
	};
}

/**
 * Reads fonts from files. This is for the browser only, and large, so load it when it is needed.
 *
 * @param files The files.
 * @return The fonts, each with its styles.
 */
export async function readFonts( files: File[] ): Promise< NewFont[] > {
	const faces = await Promise.all( files.map( readFile ) );
	return makeFamiliesFromFaces( faces ).map(
		( { fontFace, ...family } ) =>
			( { ...family, faces: fontFace } ) as unknown as NewFont
	);
}
