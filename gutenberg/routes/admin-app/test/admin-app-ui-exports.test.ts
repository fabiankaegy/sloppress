import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { describe, expect, it } from 'vitest';

function walkSourceFiles( dir: string, files: string[] = [] ): string[] {
	for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
		if (
			entry.name === 'node_modules' ||
			entry.name === 'build' ||
			entry.name === 'build-module' ||
			entry.name === 'build-types' ||
			entry.name === 'test' ||
			entry.name === 'stories'
		) {
			continue;
		}
		const full = join( dir, entry.name );
		if ( entry.isDirectory() ) {
			walkSourceFiles( full, files );
		} else if (
			/\.(?:ts|tsx|js|jsx)$/.test( entry.name ) &&
			! /\.(?:test|spec|stories)\./.test( entry.name )
		) {
			files.push( full );
		}
	}
	return files;
}

function collectUiImports( dirs: string[] ): Set< string > {
	const symbols = new Set< string >();
	const importRe =
		/import\s+(type\s+)?\{([^}]+)\}\s+from\s+['"]@wordpress\/ui['"]/g;
	for ( const dir of dirs ) {
		for ( const file of walkSourceFiles( dir ) ) {
			const code = readFileSync( file, 'utf8' );
			for ( const match of code.matchAll( importRe ) ) {
				if ( match[ 1 ] ) {
					continue;
				}
				const body = match[ 2 ]
					.replace( /\/\/[^\n]*/g, '' )
					.replace( /\/\*[\s\S]*?\*\//g, '' );
				for ( const part of body.split( ',' ) ) {
					const trimmed = part.trim();
					if ( ! trimmed || trimmed.startsWith( 'type ' ) ) {
						continue;
					}
					const name = trimmed.split( /\s+as\s+/ )[ 0 ].trim();
					if ( name ) {
						symbols.add( name );
					}
				}
			}
		}
	}
	return symbols;
}

function parseSharedUiExports( filePath: string ): Set< string > {
	const code = readFileSync( filePath, 'utf8' );
	const match = code.match(
		/export\s*\{([\s\S]*?)\}\s*from\s*['"]@wordpress\/ui['"]/
	);
	if ( ! match ) {
		throw new Error( 'Could not find @wordpress/ui re-export block' );
	}
	const body = match[ 1 ]
		.replace( /\/\/[^\n]*/g, '' )
		.replace( /\/\*[\s\S]*?\*\//g, '' );
	return new Set(
		body
			.split( ',' )
			.map( ( s ) => s.trim() )
			.filter( Boolean )
	);
}

describe( 'admin-app-ui shared exports', () => {
	it( 're-exports every @wordpress/ui symbol imported by the split admin bundles', () => {
		const gutenbergRoot = fileURLToPath(
			new URL( '../../..', import.meta.url )
		);
		const sharedExports = parseSharedUiExports(
			join( gutenbergRoot, 'packages/admin-app-ui/src/index.ts' )
		);
		const imported = collectUiImports( [
			join( gutenbergRoot, 'packages/core-fields/src/controls' ),
			join( gutenbergRoot, 'packages/dataviews/src' ),
			join( gutenbergRoot, 'routes/admin-app' ),
			join( gutenbergRoot, 'routes/admin-media' ),
			join( gutenbergRoot, 'routes/admin-post-form' ),
			join( gutenbergRoot, 'routes/admin-post-list' ),
			join( gutenbergRoot, 'routes/admin-screen' ),
		] );

		const missing = Array.from( imported )
			.filter( ( sym ) => ! sharedExports.has( sym ) )
			.sort();
		expect( missing ).toEqual( [] );
	} );
} );
