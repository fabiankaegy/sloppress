import clsx from 'clsx';
import { Fragment } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { VisuallyHidden } from '@wordpress/ui';
import type { ChangedPart, ChangedTextProps } from './types';
import styles from './style.module.css';

const TAGS = { same: 'span', old: 'del', new: 'ins', mark: 'mark' } as const;

/**
 * A sentence with its old and its new words. They are text, never HTML.
 *
 * @param props         The props.
 * @param props.parts   The pieces of the sentence.
 * @param props.isQuiet Whether what did not change steps back.
 */
export function ChangedText( { parts, isQuiet = false }: ChangedTextProps ) {
	// Not everybody sees the color and the line.
	const names = { old: __( 'Deleted:' ), new: __( 'Added:' ) };
	return (
		// The sentence can have another direction than the admin.
		<span
			dir="auto"
			className={ clsx( styles.text, isQuiet && styles[ 'is-quiet' ] ) }
		>
			{ parts.map( ( { type, text }, index ) => {
				const Tag = TAGS[ type ];
				return (
					// The sentence renders as a whole.
					<Fragment key={ index }>
						{ type === 'new' &&
							parts[ index - 1 ]?.type === 'old' &&
							' ' }
						<Tag className={ styles[ type ] }>
							{ ( type === 'old' || type === 'new' ) && (
								<VisuallyHidden className={ styles.name }>
									{ `${ names[ type ] } ` }
								</VisuallyHidden>
							) }
							{ text }
						</Tag>
					</Fragment>
				);
			} ) }
		</span>
	);
}

/**
 * Returns the sentence as somebody would read it before or after the change.
 *
 * @param parts The pieces of the sentence.
 * @param when  Which one.
 */
export const getPlainText = (
	parts: ChangedPart[],
	when: 'before' | 'after' = 'after'
) =>
	parts
		.filter( ( { type } ) => type !== ( when === 'after' ? 'old' : 'new' ) )
		.map( ( { text } ) => text )
		.join( '' );
