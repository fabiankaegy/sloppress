import type { ScreenData } from '@wordpress/routes-admin-app';

export interface Note {
	id: string;
	text: string;
}

export interface ExampleData extends ScreenData {
	notes: Note[];
	nonce: string;
}
