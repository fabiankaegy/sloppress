import clsx from 'clsx';
import { Fragment } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { VisuallyHidden } from '@wordpress/ui';
import type { ChangedPart, ChangedTextProps } from './types';
import styles from './style.module.css';

const TAGS = { same: 'span', old: 'del', new: 'ins', mark: 'mark' } as const;

/**
 * Letters that nobody sees, and signs that turn the direction of a text. With them, a new address can look like the old
 * one. Some languages and emoji need joiners and selectors, so these only count after a letter that never does. A digit
 * can be the start of an emoji.
 */
const INVISIBLE =
	/[\u00ad\u061c\u115f\u1160\u200b\u200e\u200f\u2028\u2029\u202a-\u202e\u2060-\u2069\u3164\ufeff\uffa0\u{e0000}-\u{e007f}]|(?<=[\x21-\x7e])[\u200c\u200d]|(?<=[a-z./:-])[\ufe00-\ufe0f]/giu;

/**
 * Makes them visible, such as "[U+202E]".
 *
 * @param text The text.
 */
const showInvisible = ( text: string ) =>
	text.replace(
		INVISIBLE,
		( char ) =>
			`[U+${ char.codePointAt( 0 )!.toString( 16 ).toUpperCase().padStart( 4, '0' ) }]`
	);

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
							{ type === 'same' ? text : showInvisible( text ) }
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
