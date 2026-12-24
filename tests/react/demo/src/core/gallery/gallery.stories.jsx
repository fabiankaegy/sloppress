import Gallery from './view';

export default {
	component: Gallery,
	parameters: {
		a11y: {
			options: {
				rules: {
					// A caption that is higher than its image scrolls, as in the gallery of WordPress. The keyboard
					// scrolls it in Chrome and Firefox, but not in Safari. A `tabIndex` would fix that, but then
					// people have to go through all captions, also the short ones.
					'scrollable-region-focusable': { enabled: false },
				},
			},
		},
	},
};
