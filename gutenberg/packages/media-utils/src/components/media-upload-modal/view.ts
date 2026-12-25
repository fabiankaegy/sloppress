import type { SupportedLayouts, View } from '@wordpress/dataviews';

// Layout constants - matching the picker layout types
const LAYOUT_PICKER_GRID = 'pickerGrid';
const LAYOUT_PICKER_TABLE = 'pickerTable';

export const defaultView: View = {
	type: LAYOUT_PICKER_GRID,
	fields: [],
	showTitle: false,
	titleField: 'title',
	mediaField: 'media_thumbnail',
	perPage: 50,
	filters: [],
	layout: {
		// The same as in the media library.
		previewSize: 120,
		density: 'compact',
		// Fit each thumbnail inside its square cell rather than cropping it,
		// so the media's own orientation is visible before it's inserted.
		// Users can switch back to cropped in the view options.
		mediaFit: 'contain',
	},
};

export const defaultLayouts: SupportedLayouts = {
	[ LAYOUT_PICKER_GRID ]: {
		fields: [],
		showTitle: false,
		layout: {
			// The same as in the media library.
			previewSize: 120,
			density: 'compact',
			mediaFit: 'contain',
		},
	},
	[ LAYOUT_PICKER_TABLE ]: {
		fields: [
			'filename',
			'filesize',
			'media_dimensions',
			'author',
			'date',
		],
		showTitle: true,
	},
};
