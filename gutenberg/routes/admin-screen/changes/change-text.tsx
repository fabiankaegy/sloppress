import {
	ChangedText,
	foldLines,
	getReadableLines,
	type LineGroup,
	type ReadableLine,
} from '@wordpress/admin-ui';
import { useMemo, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Button as WCButton } from '@wordpress/components';
import type { FieldDiff } from './types';

/**
 * A line of the text. What changes outside of the text is below it, as markup.
 *
 * @param props
 * @param props.line The line.
 */
function Line( {
	line: { kind, parts, code, isChanged },
}: {
	line: ReadableLine;
} ) {
	return (
		<div
			className={ `admin-app__change-line is-${ kind }` }
			data-changed={ isChanged || undefined }
		>
			{ parts.length > 0 && (
				<p>
					<ChangedText parts={ parts } />
				</p>
			) }
			{ code.length > 0 && (
				<div className="admin-app__change-code">
					<span>{ __( 'Not in the text:' ) }</span>
					<code dir="ltr">
						<ChangedText parts={ code } />
					</code>
				</div>
			) }
		</div>
	);
}

/**
 * What stays the same, behind a button that says how much it is.
 *
 * @param props
 * @param props.lines The lines.
 */
function SameLines( { lines }: { lines: ReadableLine[] } ) {
	const [ isOpen, setIsOpen ] = useState( false );
	return (
		<>
			<WCButton
				__next40pxDefaultSize
				className="admin-app__change-fold"
				size="compact"
				variant="tertiary"
				aria-expanded={ isOpen }
				onClick={ () => setIsOpen( ! isOpen ) }
			>
				{ isOpen
					? sprintf(
							/* translators: %s: Number of lines of a text. */
							_n(
								'Hide %s line that stays the same',
								'Hide %s lines that stay the same',
								lines.length
							),
							lines.length.toLocaleString()
						)
					: sprintf(
							/* translators: %s: Number of lines of a text. */
							_n(
								'%s line stays the same',
								'%s lines stay the same',
								lines.length
							),
							lines.length.toLocaleString()
						) }
			</WCButton>
			{ isOpen &&
				lines.map( ( line, index ) => (
					<Line key={ index } line={ line } />
				) ) }
		</>
	);
}

function Field( { field, hasName }: { field: FieldDiff; hasName: boolean } ) {
	const groups = useMemo(
		(): LineGroup[] => foldLines( getReadableLines( field.diff ) ),
		[ field.diff ]
	);
	return (
		<section className="admin-app__change-field">
			{ hasName && <h3>{ field.name }</h3> }
			{ groups.map( ( { type, lines }, index ) =>
				type === 'same' ? (
					<SameLines key={ index } lines={ lines } />
				) : (
					lines.map( ( line, at ) => (
						<Line key={ `${ index }-${ at }` } line={ line } />
					) )
				)
			) }
			{ field.hasSpaces && (
				<p className="admin-app__change-spaces">
					{ field.diff
						? __( 'Spaces change, too.' )
						: __( 'Only spaces change.' ) }
				</p>
			) }
		</section>
	);
}

/**
 * The old and the new text of a change, as somebody would read it. It is made of escaped text, and nothing of the change is
 * ever used as HTML, or shown as a page.
 *
 * It is all that the panel has about the content, so something else can take its place later.
 *
 * @param props
 * @param props.fields The fields that change.
 */
export function ChangeText( { fields }: { fields: FieldDiff[] } ) {
	return (
		<div className="admin-app__change-text">
			{ fields.map( ( field ) => (
				<Field
					key={ field.id }
					field={ field }
					// Without another field, everybody knows that it is the content.
					hasName={ fields.length > 1 || field.id !== 'post_content' }
				/>
			) ) }
		</div>
	);
}
