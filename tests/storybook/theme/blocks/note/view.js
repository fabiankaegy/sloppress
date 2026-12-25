document.querySelectorAll( '.wp-block-storybook-test-note > button' ).forEach( ( button ) => {
	let count = 0;
	button.addEventListener( 'click', () => {
		button.textContent = `Clicked ${ ++count } times`;
	} );
} );
