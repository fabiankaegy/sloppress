import Window from './view';

export default {
	component: Window,
	// PHP cannot render it, which is what it shows.
	tags: [ '!test' ],
	parameters: { siteAndEditor: { intended: 'PHP renders it for the editor, but it only works in a browser.' } },
};
