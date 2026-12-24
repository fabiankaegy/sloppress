/** `Pagination` in the editor: the texts are editable, and the rest is an example, as in the query loop. */

import { Fragment } from 'react';
import { __ } from '@wordpress/i18n';
import { RichText } from './editor';

const NO_FORMATS = [];

export function Pagination( { attribute, value, clientNavigation, ...props } ) {
	return <nav aria-label={ __( 'Pagination' ) } { ...props } />;
}

function PageLink( { attribute, value, onChange, children, isNext, label, placeholder, ...props } ) {
	// Without a text there is still a link, so Backspace in it must not remove the block.
	const text = <RichText { ...{ attribute, value, onChange, placeholder } } tagName="span" aria-label={ label } allowedFormats={ NO_FORMATS } disableLineBreaks onRemove={ () => {} } />;
	return (
		// The text in it is what people click and edit.
		// eslint-disable-next-line jsx-a11y/anchor-is-valid, jsx-a11y/click-events-have-key-events, jsx-a11y/no-static-element-interactions
		<a { ...props } href="#page" draggable={ false } onClick={ ( event ) => event.preventDefault() }>
			{ ! isNext && children }
			{ text }
			{ isNext && children }
		</a>
	);
}

export const PreviousPage = ( props ) => <PageLink label={ __( 'Previous page link' ) } placeholder={ __( 'Previous Page' ) } { ...props } />;

export const NextPage = ( props ) => <PageLink label={ __( 'Next page link' ) } placeholder={ __( 'Next Page' ) } { ...props } isNext />;

export function PageNumbers( { midSize = 2, tagName: Tag = 'div', ...props } ) {
	const last = midSize * 2 + 3;
	const render = ( page ) => {
		if ( page === midSize + 1 ) {
			return <span className="page-numbers current">{ page }</span>;
		}
		return page === last - 1 ? <span className="page-numbers dots">…</span> : <a className="page-numbers">{ page }</a>;
	};
	return (
		<Tag { ...props }>
			{ Array.from( { length: last }, ( _, index ) => (
				<Fragment key={ index }>
					{ render( index + 1 ) }
					{ '\n' }
				</Fragment>
			) ) }
		</Tag>
	);
}
