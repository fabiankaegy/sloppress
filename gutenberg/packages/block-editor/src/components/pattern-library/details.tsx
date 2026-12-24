import { store as blocksStore } from '@wordpress/blocks';
import type { Block } from '@wordpress/blocks';
import { useSelect } from '@wordpress/data';
import { dateI18n, getSettings } from '@wordpress/date';
import { Fragment, useMemo } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';
import { Text } from '@wordpress/ui';
import BlockIcon from '../block-icon';
import { INSERTER_PATTERN_TYPES } from '../inserter/block-patterns-tab/utils';
import type { PatternCategory } from '../inserter/types';
import type { BlockPattern } from '../../store/types';
import { COMPONENTS_GROUP } from './groups';

function getSourceLabel( { type, source }: BlockPattern ) {
	if ( type === INSERTER_PATTERN_TYPES.user ) {
		return __( 'This site' );
	}
	if ( source === 'theme' ) {
		return __( 'Theme' );
	}
	if ( source === 'plugin' ) {
		return __( 'Plugin' );
	}
	if ( source === 'core' ) {
		return __( 'WordPress' );
	}
	return source?.startsWith( 'pattern-directory' )
		? __( 'Pattern Directory' )
		: undefined;
}

/**
 * Lists what is known about a pattern, by label. Leaves out what is not.
 *
 * @param pattern    The pattern.
 * @param categories The registered categories.
 */
export function getPatternDetails(
	pattern: BlockPattern,
	categories: PatternCategory[]
): Array< [ label: string, value: string ] > {
	const isUser = pattern.type === INSERTER_PATTERN_TYPES.user;
	const keywords = pattern.keywords as string[] | undefined;
	const modified = pattern.modified as string | undefined;
	const details: Array< [ string, string | undefined ] > = [
		[
			__( 'Categories' ),
			categories
				.filter(
					( { name } ) =>
						name !== COMPONENTS_GROUP &&
						pattern.categories?.includes( name )
				)
				.map( ( { label } ) => label )
				.join( ', ' ),
		],
		[ _x( 'Source', 'pattern' ), getSourceLabel( pattern ) ],
		[ __( 'Keywords' ), keywords?.join( ', ' ) ],
		[
			__( 'Last modified' ),
			modified && dateI18n( getSettings().formats.date, modified ),
		],
		// For who writes code. Patterns of users only have a number.
		[ __( 'Name' ), isUser ? undefined : pattern.name ],
	];
	return details.filter( ( detail ): detail is [ string, string ] =>
		Boolean( detail[ 1 ] )
	);
}

/**
 * Counts the blocks of a pattern by their type, in the order they first appear.
 *
 * @param blocks The blocks.
 * @param counts Counts to add to.
 */
export function countBlocks(
	blocks: Block[],
	counts = new Map< string, number >()
) {
	blocks.forEach( ( { name, innerBlocks } ) => {
		counts.set( name, ( counts.get( name ) ?? 0 ) + 1 );
		countBlocks( innerBlocks, counts );
	} );
	return counts;
}

/**
 * What there is to know about a pattern, below its title.
 *
 * @param props
 * @param props.pattern    The pattern.
 * @param props.categories The registered categories.
 * @param props.blocks     The blocks it is made of.
 */
export function PatternDetails( {
	pattern,
	categories,
	blocks,
}: {
	pattern: BlockPattern;
	categories: PatternCategory[];
	blocks: Block[];
} ) {
	const details = getPatternDetails( pattern, categories );
	const counts = useMemo( () => [ ...countBlocks( blocks ) ], [ blocks ] );
	const { getBlockType } = useSelect( blocksStore );

	return (
		<>
			{ details.length > 0 && (
				<dl className="block-editor-pattern-details">
					{ details.map( ( [ label, value ] ) => (
						<div key={ label }>
							<Text render={ <dt /> }>{ label }</Text>
							<Text render={ <dd /> }>
								{ /* Names are long, and break best after the slash. */ }
								{ value.split( /(?<=\/)/ ).map( ( part ) => (
									<Fragment key={ part }>
										{ part }
										<wbr />
									</Fragment>
								) ) }
							</Text>
						</div>
					) ) }
				</dl>
			) }
			{ counts.length > 0 && (
				<div className="block-editor-pattern-blocks">
					<Text variant="heading-sm" render={ <h3 /> }>
						{ __( 'Blocks' ) }
					</Text>
					<ul>
						{ counts.map( ( [ name, count ] ) => {
							const type = getBlockType( name );
							return (
								<li key={ name }>
									<BlockIcon icon={ type?.icon } />
									<Text>{ type?.title ?? name }</Text>
									{ count > 1 && (
										<Text className="block-editor-pattern-library__count">
											{ count }
										</Text>
									) }
								</li>
							);
						} ) }
					</ul>
				</div>
			) }
		</>
	);
}
