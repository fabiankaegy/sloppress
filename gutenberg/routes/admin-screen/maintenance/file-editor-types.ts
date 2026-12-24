import type { FormField } from './types';

/** A file, or a folder with files. */
export interface FileNode {
	name: string;
	/** Only a file has one. */
	path?: string;
	/** What a file of a theme is for. */
	title?: string;
	files?: FileNode[];
}

export interface FileForm {
	label: string;
	content: string;
	url: string;
	fields: FormField[];
	/** The label of the button. Null when the server can not change the file. */
	submit: string | null;
	/** What to do about that. HTML. */
	readOnly: string | null;
	/** HTML. */
	notices: string[];
	/** The functions of WordPress and PHP in the file. */
	functions: string[];
	lookUpUrl: string;
	/** Null when the user turned off the colors of the syntax. */
	codeEditor: Record< string, unknown > | null;
}

export interface FileWarning {
	title: string;
	/** HTML. */
	texts: string[];
	back: { label: string; url: string };
	confirm: string;
	pointer: string;
}

/** What `wp_admin_app_read_file_editor()` returns. */
export interface FileEditor {
	type: 'file-editor';
	itemType: 'plugin' | 'theme';
	item: string;
	picker: { label: string; elements: { value: string; label: string }[] };
	filesLabel: string;
	files: FileNode[];
	path: string;
	/** HTML about the parent of a theme. */
	note: string | null;
	editor: FileForm | null;
	warning: FileWarning | null;
}
