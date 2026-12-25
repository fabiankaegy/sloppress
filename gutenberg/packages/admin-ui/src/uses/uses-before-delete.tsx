import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Stack, Text } from '@wordpress/ui';
import { getUses } from './get-uses';
import styles from './style.module.css';
import type { Uses, UsesBeforeDeleteProps } from './types';
import { UsesList } from './uses-list';

const REQUESTS_AT_ONCE = 4;

/**
 * Finds out where some items are used, once for each time that the component mounts.
 *
 * @param items The items, with the post type and the ID of each.
 * @return The uses of each item, with `null` for those that could not be checked.
 *         `undefined` while it still looks.
 */
export function useUsesOfItems(
	items: Pick< UsesBeforeDeleteProps[ 'items' ][ number ], 'type' | 'id' >[]
) {
	const [ uses, setUses ] = useState< ( Uses | null )[] >();

	useEffect( () => {
		let isCurrent = true;
		const results: ( Uses | null )[] = [];
		let next = 0;
		const work = async () => {
			while ( isCurrent && next < items.length ) {
				const index = next++;
				const { type, id } = items[ index ];
				results[ index ] = await getUses( type, id ).catch(
					() => null
				);
			}
		};
		Promise.all( Array.from( { length: REQUESTS_AT_ONCE }, work ) ).then(
			() => isCurrent && setUses( results )
		);
		return () => {
			isCurrent = false;
		};
		// The question is about the items that it was opened with.
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [] );

	return uses;
}

/**
 * Returns the title of the question whether to delete some items.
 *
 * @param items The items.
 */
export function getDeleteTitle(
	items: Pick< UsesBeforeDeleteProps[ 'items' ][ number ], 'title' >[]
) {
	return items.length === 1
		? // translators: %s: The name of a pattern, a file, or another item.
			sprintf( __( 'Delete “%s”?' ), items[ 0 ].title )
		: sprintf(
				// translators: %d: Number of items.
				_n( 'Delete %d item?', 'Delete %d items?', items.length ),
				items.length
			);
}

function getSentence( type: string, uses: Uses ) {
	if ( uses.state !== 'used' ) {
		return uses.message;
	}
	if ( type === 'wp_template' ) {
		return [
			uses.message,
			__( 'WordPress uses another template there instead.' ),
		].join( ' ' );
	}
	const sentence = sprintf(
		// translators: %s: List of places, such as "3 pages, 7 posts, and 1 template part".
		__( 'It disappears from %s.' ),
		uses.where
	);
	return uses.complete
		? sentence
		: [ sentence, __( 'Not all content is counted yet.' ) ].join( ' ' );
}

/**
 * Says what happens to the places that use some items when these are deleted, for the
 * question whether to do that.
 *
 * @param props       The props.
 * @param props.items The items.
 * @param props.uses  Their uses, from `useUsesOfItems()`.
 */
export function UsesBeforeDelete( { items, uses }: UsesBeforeDeleteProps ) {
	const failed = __( 'Could not check where this is used.' );

	if ( ! uses ) {
		return <Text role="status">{ __( 'Looking for uses…' ) }</Text>;
	}
	if ( items.length === 1 ) {
		return uses[ 0 ] ? (
			<UsesList
				uses={ uses[ 0 ] }
				message={ getSentence( items[ 0 ].type, uses[ 0 ] ) }
			/>
		) : (
			<Text>{ failed }</Text>
		);
	}

	const rest = uses.filter( ( entry ) => entry?.state === 'none' );
	if ( rest.length === items.length ) {
		return <Text>{ rest[ 0 ]!.message }</Text>;
	}
	return (
		<Stack direction="column" gap="lg">
			<ul className={ styles.items }>
				{ items.map( ( { type, id, title }, index ) => {
					const entry = uses[ index ];
					return (
						entry?.state !== 'none' && (
							<li key={ id }>
								<strong>{ title }</strong>
								<br />
								{ entry ? getSentence( type, entry ) : failed }
							</li>
						)
					);
				} ) }
			</ul>
			{ rest.length > 0 && (
				<Text>
					{ sprintf(
						// translators: %d: Number of items.
						_n(
							'No uses found for %d other item. The code and the options of plugins were not checked.',
							'No uses found for %d other items. The code and the options of plugins were not checked.',
							rest.length
						),
						rest.length
					) }
				</Text>
			) }
		</Stack>
	);
}
