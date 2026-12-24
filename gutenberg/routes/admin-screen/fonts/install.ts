import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { RequestError } from '@wordpress/routes-admin-app';

/** A style to install, with its files. */
export interface NewFace {
	fontFamily: string;
	fontStyle: string;
	fontWeight: string;
	preview?: string;
	files: File[];
}

export interface NewFont {
	name: string;
	slug: string;
	fontFamily: string;
	preview?: string;
	faces: NewFace[];
}

/** An installed font, as far as this needs it. */
interface InstalledFont {
	slug: string;
	postId: number | null;
	faces: { key: string }[];
}

const PATH = '/wp/v2/font-families';

/**
 * The same as `wp_admin_app_get_font_face_key()` in PHP.
 * @param root0
 * @param root0.fontStyle
 * @param root0.fontWeight
 */
export const getFaceKey = ( { fontStyle, fontWeight }: NewFace ) =>
	`${ fontStyle } ${ fontWeight }`;

/**
 * Loads the files of a style from the server of its collection.
 *
 * @param src The addresses.
 */
export async function downloadFiles( src: string | string[] ) {
	return Promise.all(
		[ src ].flat().map( async ( url ) => {
			const response = await fetch( url ).catch( () => null );
			if ( ! response?.ok ) {
				throw new RequestError(
					__( 'The files of the font could not be downloaded.' )
				);
			}
			const blob = await response.blob();
			return new File( [ blob ], url.split( '/' ).pop()!, {
				type: blob.type,
			} );
		} )
	);
}

/**
 * Stores a font on the site.
 *
 * @param font       The font, with the styles to add.
 * @param font.faces
 * @param installed  The installed fonts.
 * @return The slug, the keys of the styles that are there now, and what went wrong with others.
 */
export async function installFont(
	{ faces, ...settings }: NewFont,
	installed: InstalledFont[]
) {
	const existing = installed.find( ( { slug } ) => slug === settings.slug );
	let id = existing?.postId;
	if ( ! id ) {
		const body = new FormData();
		body.append( 'font_family_settings', JSON.stringify( settings ) );
		( { id } = await apiFetch< { id: number } >( {
			path: PATH,
			method: 'POST',
			body,
		} ) );
	}

	const keys: string[] = [];
	const errors = new Set< string >();
	// One after another, because the first one creates the folder.
	for ( const face of faces ) {
		const key = getFaceKey( face );
		if ( existing?.faces.some( ( other ) => other.key === key ) ) {
			keys.push( key );
			continue;
		}
		const { files, ...definition } = face;
		const body = new FormData();
		files.forEach( ( file, index ) =>
			body.append( `file-${ index }`, file, file.name )
		);
		const src = files.map( ( file, index ) => `file-${ index }` );
		body.append(
			'font_face_settings',
			JSON.stringify( {
				...definition,
				src: src.length === 1 ? src[ 0 ] : src,
			} )
		);
		try {
			await apiFetch( {
				path: `${ PATH }/${ id }/font-faces`,
				method: 'POST',
				body,
			} );
			keys.push( key );
		} catch ( error ) {
			errors.add( ( error as Error ).message );
		}
	}
	if ( ! existing && faces.length && ! keys.length ) {
		// A font without styles would be of no use.
		await apiFetch( {
			path: `${ PATH }/${ id }?force=true`,
			method: 'DELETE',
		} );
	}
	return { slug: settings.slug, keys, errors: Array.from( errors ) };
}
