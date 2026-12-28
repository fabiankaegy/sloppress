import { Fragment, memo, useMemo } from '@wordpress/element';
import type { ReactNode } from 'react';
import { __ } from '@wordpress/i18n';
import { readText, type Block, type Inline, type List } from './markdown';
import { InlinePart, Part } from './parts';

function renderInline( content: Inline[] ): ReactNode {
	return content.map( ( inline, index ) => {
		switch ( inline.type ) {
			case 'text':
				return <Fragment key={ index }>{ inline.text }</Fragment>;
			case 'code':
				return <code key={ index }>{ inline.text }</code>;
			case 'strong':
				return (
					<strong key={ index }>
						{ renderInline( inline.content ) }
					</strong>
				);
			case 'em':
				return (
					<em key={ index }>{ renderInline( inline.content ) }</em>
				);
			default:
				return <InlinePart key={ index } reference={ inline } />;
		}
	} );
}

function renderList( { start, items }: List ) {
	const children = items.map( ( { content, list }, index ) => (
		<li key={ index }>
			{ renderInline( content ) }
			{ list && renderList( list ) }
		</li>
	) );
	return start === null ? (
		<ul>{ children }</ul>
	) : (
		<ol start={ start }>{ children }</ol>
	);
}

function renderBlock( block: Block ) {
	switch ( block.type ) {
		case 'paragraph':
			return <p>{ renderInline( block.content ) }</p>;
		case 'heading':
			// All of them look the same, below the words of the person.
			return <h3>{ renderInline( block.content ) }</h3>;
		case 'quote':
			return <blockquote>{ renderInline( block.content ) }</blockquote>;
		case 'code':
			return (
				<pre>
					<code>{ block.text }</code>
				</pre>
			);
		case 'rule':
			return <hr />;
		case 'list':
			return renderList( block );
		case 'table':
			return (
				<div
					className="assistant__table"
					role="region"
					aria-label={ __( 'Table' ) }
					// It scrolls on its own when it is too wide.

					tabIndex={ 0 }
				>
					<table>
						<thead>
							<tr>
								{ block.head.map( ( cell, index ) => (
									<th key={ index } scope="col">
										{ renderInline( cell ) }
									</th>
								) ) }
							</tr>
						</thead>
						<tbody>
							{ block.rows.map( ( row, index ) => (
								<tr key={ index }>
									{ row.map( ( cell, column ) => (
										<td key={ column }>
											{ renderInline( cell ) }
										</td>
									) ) }
								</tr>
							) ) }
						</tbody>
					</table>
				</div>
			);
		case 'reference':
			return <Part reference={ block } />;
	}
}

/** While the end of a text is written, everything above it stays as it is. */
const TextBlock = memo(
	( { block }: { block: Block; source: string; isLast: boolean } ) =>
		renderBlock( block ),
	( before, after ) =>
		before.source === after.source && ! before.isLast && ! after.isLast
);

/**
 * The text of the model.
 *
 * @param props
 * @param props.text   Markdown with references.
 * @param props.isOpen Whether it is still being written.
 */
export function Text( { text, isOpen }: { text: string; isOpen: boolean } ) {
	const blocks = useMemo( () => readText( text, isOpen ), [ text, isOpen ] );
	return (
		<>
			{ blocks.map( ( { source, block }, index ) => (
				<TextBlock
					key={ index }
					source={ source }
					block={ block }
					isLast={ isOpen && index === blocks.length - 1 }
				/>
			) ) }
		</>
	);
}
