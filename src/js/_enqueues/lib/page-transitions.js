/**
 * Moves the featured image of a post between a list and the post, in both directions.
 *
 * The browser loads the pages and moves between them. It has to know which image is the same on both pages, and where
 * a movement was when someone turned around halfway. Without this script, or in a browser that does not know view
 * transitions between pages, links work as always.
 *
 * It is printed in the head, because `pagereveal` fires before the first frame.
 *
 * @output wp-includes/js/page-transitions.js
 */
( () => {
	/*
	 * What the page before tells this one. Without storage, because someone does not allow it, a transition always starts
	 * at its beginning.
	 */
	const store = ( value ) => {
		try {
			window.sessionStorage.setItem(
				'wp-page-transition',
				JSON.stringify( value )
			);
		} catch {}
	};
	const restore = () => {
		try {
			return JSON.parse(
				window.sessionStorage.getItem( 'wp-page-transition' )
			);
		} catch {}
	};

	const address = ( url ) => {
		const { pathname, search } = new URL( url, window.location.href );
		return pathname + search;
	};

	const isInView = ( element ) => {
		const { top, bottom, width } = element.getBoundingClientRect();
		return width > 0 && bottom > 0 && top < window.innerHeight;
	};

	/*
	 * Finds the images that stand for an address. In a list, it is the one of the post with this link, and on the page
	 * of the post, it is its own.
	 */
	const findImages = ( url ) => {
		const target = address( url );
		const linked = [];
		const own = [];
		document
			.querySelectorAll( '.wp-block-post-featured-image img' )
			.forEach( ( image ) => {
				const post = image.closest( '.wp-block-post' );
				const link =
					image.closest( 'a[href]' ) ??
					post?.querySelector( '.wp-block-post-title a[href]' );
				if ( link && address( link.href ) === target ) {
					linked.push( image );
				} else if (
					! post &&
					target === address( window.location.href )
				) {
					own.push( image );
				}
			} );
		return { linked, own };
	};

	/*
	 * An image that nobody sees does not move. But when someone goes back, the first frame can come before the list is
	 * scrolled to where it was. An image that the theme or a plugin already named is left alone.
	 */
	const chooseImage = ( url, isScrolled ) => {
		const { linked, own } = findImages( url );
		const image =
			[ ...linked, ...own ].find( isInView ) ??
			( isScrolled ? undefined : linked[ 0 ] );
		const name =
			image && window.getComputedStyle( image ).viewTransitionName;
		return name === 'none' ? image : undefined;
	};

	/*
	 * Holds the first frame until the image is there, because the browser can show a page before all of it arrived.
	 * Until then, people see the page before it.
	 */
	const waitForImage = ( url ) => {
		const link = document.createElement( 'link' );
		link.rel = 'expect';
		link.href = '#wp-page-transition'; // Nothing has this ID. Removing the link is what ends the wait.
		link.setAttribute( 'blocking', 'render' );

		const observer = new window.MutationObserver( () => {
			const { linked, own } = findImages( url );
			if ( linked.length || own.length ) {
				stop();
			}
		} );
		const stop = () => {
			observer.disconnect();
			link.remove();
		};
		document.head.append( link );
		observer.observe( document, { childList: true, subtree: true } );
		window.setTimeout( stop, 100 );
	};

	let named = [];
	const removeNames = () => {
		named.forEach( ( { style } ) => {
			style.viewTransitionName = '';
			style.viewTransitionClass = '';
		} );
		named = [];
	};

	const nameImages = ( from, to, transition, isScrolled = true ) => {
		removeNames();
		new Set( [ from, to ] ).forEach( ( url ) => {
			const image = chooseImage( url, isScrolled );
			if ( image ) {
				image.style.viewTransitionName =
					'wp-post-' + address( url ).replace( /[^\w-]+/g, '_' );
				image.style.viewTransitionClass = 'wp-post-image';
				named.push( image );
			}
		} );

		// When someone turned around, the names already belong to the next transition.
		const mine = named;
		transition.finished.finally( () => mine === named && removeNames() );
	};

	const getParts = () =>
		document.getAnimations().flatMap( ( { effect } ) => {
			const [ pseudo, part, name ] =
				/^::view-transition-(group|old|new)\((.+)\)$/.exec(
					effect?.pseudoElement ?? ''
				) ?? [];
			return part ? [ { effect, pseudo, part, name } ] : [];
		} );

	let lastFrame = null;
	const readFrame = () => {
		lastFrame = { time: window.performance.now(), names: {} };
		getParts().forEach( ( { pseudo, part, name } ) => {
			const { transform, width, height, opacity } =
				window.getComputedStyle( document.documentElement, pseudo );
			lastFrame.names[ name ] = {
				...lastFrame.names[ name ],
				[ part ]:
					part === 'group' ? { transform, width, height } : +opacity,
			};
		} );
	};

	const startFrom = ( names ) =>
		getParts().forEach( ( { effect, part, name } ) => {
			const before = names[ name ];
			if ( ! before ) {
				return;
			}
			const [ first, ...others ] = effect
				.getKeyframes()
				.map( ( { computedOffset, ...keyframe } ) => keyframe );
			if ( part === 'group' ) {
				Object.assign( first, before.group );
			} else if ( before.new !== undefined ) {
				// What faded in before is what fades out now.
				first.opacity = part === 'old' ? before.new : 1 - before.new;
			}
			effect.setKeyframes( [ first, ...others ] );
		} );

	/*
	 * While something moves, the browser gives every click to the page, and not to the link under the pointer. So a
	 * press ends the transition, and the click goes on to what is there.
	 */
	const passOnClicks = ( transition ) => {
		const page = document.documentElement;
		const ended = new window.AbortController();
		transition.finished.finally( () => ended.abort() );

		window.addEventListener(
			'pointerdown',
			( { target } ) => {
				if ( target !== page ) {
					return;
				}
				lastFrame = null;
				transition.skipTransition();
				window.addEventListener(
					'click',
					( event ) => {
						const element = document.elementFromPoint(
							event.clientX,
							event.clientY
						);
						if (
							event.target === page &&
							element &&
							element !== page
						) {
							event.stopImmediatePropagation();
							element.dispatchEvent(
								new window.MouseEvent( 'click', event )
							);
						}
					},
					{ once: true, capture: true }
				);
			},
			{ once: true, capture: true, signal: ended.signal }
		);
	};

	window.addEventListener( 'pageswap', ( { viewTransition, activation } ) => {
		if ( ! viewTransition || ! activation?.entry?.url ) {
			return;
		}
		nameImages(
			window.location.href,
			activation.entry.url,
			viewTransition
		);

		// The transition that brought someone here is already over at this point, so only its last frame can tell.
		const isMoving = window.performance.now() - lastFrame?.time < 100;
		store( {
			// Going to a post, its image is the same on the next page. Coming from one, it is the one of this page.
			image: [ activation.entry.url, window.location.href ].find(
				( url ) => {
					const { linked, own } = findImages( url );
					return [ ...linked, ...own ].some( ( image ) =>
						named.includes( image )
					);
				}
			),
			names: isMoving ? lastFrame.names : {},
		} );
	} );

	window.addEventListener( 'pagereveal', ( { viewTransition } ) => {
		// It is only for this page, and not for one that someone opens later.
		const before = restore() ?? { names: {} };
		store( null );

		const activation = window.navigation?.activation;
		const from = activation?.from?.url;
		if ( ! viewTransition || ! from ) {
			return;
		}
		nameImages(
			from,
			window.location.href,
			viewTransition,
			activation.navigationType !== 'traverse'
		);
		passOnClicks( viewTransition );

		let frame;
		const follow = () => {
			readFrame();
			frame = window.requestAnimationFrame( follow );
		};
		viewTransition.ready.then(
			() => {
				startFrom( before.names );
				follow();
			},
			() => {} // The browser skipped the transition, and shows the page at once.
		);
		viewTransition.finished.finally( () =>
			window.cancelAnimationFrame( frame )
		);
	} );

	const { image } = restore() ?? {};
	if ( image ) {
		waitForImage( image );
	}
} )();
