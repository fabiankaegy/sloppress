/**
 * Marks the section that someone reads, and names it on the button of the dropdown.
 *
 * Only for a table of contents that is a dropdown in some spaces. The script next to the block
 * opens and closes the list, see `wp-includes/block-supports/display-as.php`.
 * @param block
 */
function followSection( block: HTMLElement ) {
	const label = block.querySelector( '.wp-block-table-of-contents__label' );
	const links = [
		...block.querySelectorAll< HTMLAnchorElement >( 'a[href*="#"]' ),
	];
	const sections = links.flatMap( ( link ) => {
		// The other pages of a post are not here.
		const heading =
			link.pathname === window.location.pathname &&
			document.getElementById(
				decodeURIComponent( link.hash.slice( 1 ) )
			);
		return heading ? [ { link, heading } ] : [];
	} );
	if ( ! label || ! sections.length ) {
		return;
	}

	const title = label.textContent;
	let current: HTMLAnchorElement | undefined;
	let isWaiting = false;
	const update = () => {
		isWaiting = false;
		const next = sections.findLast(
			( { heading } ) =>
				heading.getBoundingClientRect().top < window.innerHeight / 3
		)?.link;
		if ( next === current ) {
			return;
		}
		current?.removeAttribute( 'aria-current' );
		next?.setAttribute( 'aria-current', 'true' );
		label.textContent = next?.textContent || title;
		// The name also says what the button is for.
		if ( next ) {
			label.parentElement!.setAttribute(
				'aria-label',
				`${ title }: ${ next.textContent }`
			);
		} else {
			label.parentElement!.removeAttribute( 'aria-label' );
		}
		current = next;
	};
	const wait = () => {
		if ( ! isWaiting ) {
			isWaiting = true;
			window.requestAnimationFrame( update );
		}
	};
	window.addEventListener( 'scroll', wait, { passive: true } );
	window.addEventListener( 'resize', wait );
	update();
}

document
	.querySelectorAll< HTMLElement >(
		'.wp-block-table-of-contents[data-wp-display-as]'
	)
	.forEach( followSection );
