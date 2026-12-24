import { readFileSync } from 'node:fs';
import glob from 'fast-glob';
import { describe, expect, it } from 'vitest';

describe( 'inspector panels of the block library', () => {
	it( 'have a name or are the Settings panel, so that plugins can add controls to them', () => {
		const panels = glob
			.sync( 'packages/block-library/src/**/*.tsx', {
				ignore: [
					// Deprecated.
					'**/text-columns/edit.tsx',
					// Shows a warning and has no controls.
					'**/description-list/structure-warning.tsx',
				],
			} )
			.flatMap( ( file ) =>
				readFileSync( file, 'utf8' )
					.split( /<(?:ToolsPanel|PanelBody)\b(?! \})/ )
					.slice( 1 )
					// The props end before the next element.
					.map( ( source ) => ( {
						file,
						props: source.split( '<' )[ 0 ],
					} ) )
			);

		expect( panels.length ).toBeGreaterThan( 50 );
		expect(
			panels
				.filter(
					( { props } ) =>
						! /\sname=/.test( props ) &&
						! props.includes( "label={ __( 'Settings' ) }" )
				)
				.map( ( { file } ) => file )
		).toEqual( [] );
	} );
} );
