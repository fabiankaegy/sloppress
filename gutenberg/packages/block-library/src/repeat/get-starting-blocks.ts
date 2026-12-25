import { createBlock, getBlockBindingsSource } from '@wordpress/blocks';
import type { Block, BlockBindingsSourceField } from '@wordpress/blocks';
import { select } from '@wordpress/data';
import { escapeHTML } from '@wordpress/escape-html';

const SOURCE = 'core/item';

type Part = {
	label: string;
	args: BlockBindingsSourceField[ 'args' ];
	type?: string;
	alongside?: Record< string, BlockBindingsSourceField[ 'args' ] >;
};

const bind = ( attributes: Record< string, Part[ 'args' ] > ) => ( {
	metadata: {
		bindings: Object.fromEntries(
			Object.entries( attributes ).map( ( [ name, args ] ) => [
				name,
				{ source: SOURCE, args },
			] )
		),
	},
} );

/**
 * Returns blocks that show the parts of an item, to start a design from: its
 * images, the first text as a heading, and the other texts below it.
 *
 * @param fields The parts that an item has.
 */
export function getStartingBlocks( fields: BlockBindingsSourceField[] ) {
	const parts = getBlockBindingsSource( SOURCE )?.getFieldsList?.( {
		select,
		context: { 'repeat/item': { fields } },
	} ) as Part[];
	const types = new Map(
		fields.map( ( { args, type } ) => [ args.property, type ] )
	);
	const images = parts.filter( ( { alongside } ) => alongside?.alt );
	// The alternative text and the caption are not texts of their own.
	const imagePaths = images.map( ( { args } ) =>
		args.property.replace( /url$/, '' )
	);
	const texts = parts.filter(
		( { type, args } ) =>
			type === 'string' &&
			types.get( args.property ) !== 'url' &&
			! imagePaths.some( ( path ) =>
				[ 'alt', 'caption', 'name' ].some(
					( name ) => args.property === path + name
				)
			)
	);

	let hasHeading = texts.length < 2;
	return [ ...images, ...texts ].map( ( part ): Block => {
		if ( images.includes( part ) ) {
			return createBlock(
				'core/image',
				bind( { url: part.args, ...part.alongside } )
			);
		}
		if ( types.get( part.args.property ) === 'date' ) {
			// In a sentence, a date has a format.
			return createBlock( 'core/paragraph', {
				content: `<data class="wp-bit" value="${ SOURCE }" data-property="${
					part.args.property
				}">${ escapeHTML( part.label ) }</data>`,
			} );
		}
		if ( ! hasHeading ) {
			hasHeading = true;
			return createBlock( 'core/heading', {
				level: 3,
				...bind( { content: part.args } ),
			} );
		}
		return createBlock( 'core/paragraph', bind( { content: part.args } ) );
	} );
}
