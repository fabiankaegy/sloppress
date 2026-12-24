import { getContext, getElement, store } from '@wordpress/interactivity';
import { getRelativeDateText } from './relative-date';
import type { RelativeDate } from './relative-date';

const { state } = store(
	'core/bits',
	{
		state: { now: Date.now() / 1000 },
		callbacks: {
			/**
			 * Keeps a relative date current, also in a page from a cache.
			 */
			updateRelativeDate() {
				const text = getRelativeDateText(
					getContext< RelativeDate >(),
					state.now,
					document.documentElement.lang
				);
				const node = getElement().ref?.firstChild;
				if ( text && node instanceof Text && node.data !== text ) {
					node.data = text;
				}
			},
		},
	},
	{ lock: true }
);

const update = () => {
	state.now = Date.now() / 1000;
};

// Every second would be restless, and nobody waits for a minute to pass.
setInterval( update, 10000 );

// A page that comes back from the background may be hours old.
document.addEventListener( 'visibilitychange', update );
