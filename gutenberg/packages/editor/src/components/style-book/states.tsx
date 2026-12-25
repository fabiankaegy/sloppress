import { transformStyles } from '@wordpress/block-editor';
import type { Block, BlockStyle } from '@wordpress/blocks';
import {
	__unstableGeneratePreviewStateStyles as generatePreviewStateStyles,
	type GlobalStylesConfig,
} from '@wordpress/global-styles-engine';
import { __unstableGetValidPseudoStates as getValidPseudoStates } from '@wordpress/global-styles-ui';
import { __ } from '@wordpress/i18n';
import type { BlockExample } from './types';

/** An example of one block or element in one of its states or styles. */
export interface StateExample extends BlockExample {
	/** The name of the block style. */
	variation?: string;
	/** What makes it look as if it were in the state. Only an example without it opens something. */
	css?: string;
}

/** The elements whose styles a block has too. */
const ELEMENT_OF_BLOCK: Record< string, string > = {
	'core/button': 'button',
	'core/navigation-link': 'link',
};

const ELEMENT_EXAMPLES: Record< string, () => React.JSX.Element > = {
	button: () => (
		<button className="wp-element-button" type="button">
			{ __( 'Call to action' ) }
		</button>
	),
	link: () => <a href="#anchor">{ __( 'A link' ) }</a>,
};

/**
 * Returns the example of an element that has states.
 *
 * @param element The name of the element.
 */
export function getElementExample( element: string ): StateExample | undefined {
	return ELEMENT_EXAMPLES[ element ]
		? {
				name: element,
				title: element,
				category: 'text',
				content: ELEMENT_EXAMPLES[ element ](),
				css: '',
			}
		: undefined;
}

/**
 * Shows the blocks of an example with a block style.
 *
 * @param blocks    The blocks.
 * @param variation The name of the block style.
 */
export function applyVariation(
	blocks: BlockExample[ 'blocks' ],
	variation: string
): Block | Block[] {
	const apply = ( block: Block ): Block => ( {
		...block,
		attributes: {
			...block.attributes,
			style: undefined,
			className: `is-style-${ variation }`,
		},
	} );
	return Array.isArray( blocks ) ? blocks.map( apply ) : apply( blocks! );
}

/** What browsers do for the keyboard focus. Themes often only change its color. */
const FOCUS_RING =
	':where(a, button, .wp-block-button__link) { outline: auto 1px; }';

/**
 * Returns the CSS that shows an example in a state, such as `:hover`. A page can not be hovered in
 * several places at once, so the styles of the state become those of this example.
 *
 * @param id     The ID of the example.
 * @param styles The styles of the state, by the name of a block or element. Later ones win.
 */
function getStateCss( id: string, styles: [ string, object | undefined ][] ) {
	return transformStyles(
		[
			{ css: id.endsWith( ':focus-visible' ) ? FOCUS_RING : '' },
			...styles
				.filter( ( [ , style ] ) => style )
				.map( ( [ name, style ] ) => ( {
					css: generatePreviewStateStyles( style, name ),
				} ) ),
		],
		`[id="${ id }"][id]`
	).join( '' );
}

/**
 * Returns a block or an element with all of its states and styles, to compare them.
 *
 * @param example     The example of the block or element.
 * @param config      The styles of the site.
 * @param blockStyles The styles that the block has.
 * @param variation   The block style that is open. The others do not show then.
 */
export function getStateExamples(
	example: StateExample,
	config: GlobalStylesConfig,
	blockStyles: BlockStyle[] = [],
	variation?: string
): StateExample[] {
	const { name } = example;
	const base: StateExample = variation
		? {
				...example,
				variation,
				blocks: applyVariation( example.blocks, variation ),
			}
		: example;

	const { elements, blocks } = ( config.styles ?? {} ) as Record<
		string,
		Record< string, any > | undefined
	>;
	const element = ELEMENT_OF_BLOCK[ name ] ?? name;
	const states = getValidPseudoStates( name )
		// The example is not a link that leads somewhere, or was visited.
		.filter( ( { value } ) => value !== ':link' && value !== ':any-link' )
		.map( ( { value, label } ) => ( {
			...base,
			name: name + value,
			title: label,
			css: getStateCss(
				`example-${ name }${ value }`,
				// What has the keyboard focus also matches `:focus`.
				( value === ':focus-visible'
					? [ ':focus', value ]
					: [ value ]
				).flatMap( ( state ) => [
					[ element, elements?.[ element ]?.[ state ] ],
					[ name, blocks?.[ name ]?.[ state ] ],
					[
						name,
						variation &&
							blocks?.[ name ]?.variations?.[ variation ]?.[
								state
							],
					],
				] )
			),
		} ) );
	const others = variation
		? []
		: blockStyles
				.filter( ( style ) => ! style.isDefault )
				.map( ( style ) => ( {
					...example,
					name: `${ name }/${ style.name }`,
					title: style.label ?? style.name,
					variation: style.name,
					blocks: applyVariation( example.blocks, style.name ),
				} ) );

	if ( ! states.length && ! others.length ) {
		return [ base ];
	}
	return [
		{
			...base,
			title: variation ? example.title : __( 'Default' ),
		},
		...states,
		...others,
	];
}
