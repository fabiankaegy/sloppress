/**
 * Changes the states of posts when their time comes, such as an event that is over.
 *
 * The page can be from a cache, or stay open for a long time. Blocks have the times in
 * `data-wp-state-times`, and this updates `data-wp-state`. It asks no server.
 *
 * @output wp-includes/js/content-states.js
 */
( () => {
	// Longer timeouts than this run at once.
	const LONGEST_TIMEOUT = 2 ** 31 - 1;
	let timer;

	const update = () => {
		const now = Date.now();
		let next = Infinity;
		document
			.querySelectorAll( '[data-wp-state-times]' )
			.forEach( ( element ) => {
				const states = new Set(
					( element.dataset.wpState || '' )
						.split( ' ' )
						.filter( Boolean )
				);
				Object.entries(
					JSON.parse( element.dataset.wpStateTimes )
				).forEach( ( [ name, times ] ) => {
					const [ from, until ] = times.map(
						( time ) => time && time * 1000
					);
					const isIn =
						( ! from || from <= now ) && ( ! until || now < until );
					states[ isIn ? 'add' : 'delete' ]( name );
					[ from, until ].forEach( ( time ) => {
						if ( time > now ) {
							next = Math.min( next, time );
						}
					} );
				} );
				const value = [ ...states ].join( ' ' );
				if ( value !== element.dataset.wpState ) {
					element.dataset.wpState = value;
				}
			} );
		clearTimeout( timer );
		if ( next < Infinity ) {
			timer = setTimeout(
				update,
				Math.min( next - now, LONGEST_TIMEOUT )
			);
		}
	};

	update();
	// Timers wait while a computer sleeps, and in a page that the back button brings back.
	document.addEventListener( 'visibilitychange', update );
	window.addEventListener( 'pageshow', update );
	// The next page of a list can come without a page load.
	document.querySelectorAll( '[data-wp-router-region]' ).forEach( ( region ) =>
		new MutationObserver( update ).observe( region, {
			childList: true,
			subtree: true,
			attributeFilter: [ 'data-wp-state-times' ],
		} )
	);
} )();
