'use client';

import { useNavigation } from '@wordpress/react-server';
import { __ } from '@wordpress/i18n';

/** Goes to other pages of the list. The links and the form also work without JavaScript. */
export function Browser( { search, previous, next, children, ...props } ) {
	const { navigate, prefetch, isPending } = useNavigation();
	const find = ( text ) => {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'posts-page' );
		url.searchParams.set( 'posts-search', text );
		navigate( url.href, { replace: true } );
	};
	const link = ( href, rel, label ) =>
		href && (
			<a
				key={ rel }
				href={ href }
				rel={ rel }
				onMouseEnter={ () => prefetch( href ) }
				onClick={ ( event ) => {
					if ( ! event.metaKey && ! event.ctrlKey && ! event.shiftKey && ! event.altKey ) {
						event.preventDefault();
						navigate( href );
					}
				} }
			>
				{ label }
			</a>
		);
	return (
		<div { ...props } aria-busy={ isPending }>
			<form role="search" onSubmit={ ( event ) => event.preventDefault() }>
				<input type="search" name="posts-search" defaultValue={ search } onChange={ ( event ) => find( event.target.value ) } placeholder={ __( 'Search posts' ) } aria-label={ __( 'Search posts' ) } />
			</form>
			{ children.length ? <ul>{ children }</ul> : <p>{ __( 'Nothing found.' ) }</p> }
			<nav aria-label={ __( 'Pages' ) }>
				{ link( previous, 'prev', __( '← Newer' ) ) }
				{ link( next, 'next', __( 'Older →' ) ) }
			</nav>
		</div>
	);
}
