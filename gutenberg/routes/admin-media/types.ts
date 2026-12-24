/** What `wp_admin_app_get_file()` returns. */
export interface FileData {
	/** The ID of the attachment. */
	id: string;
	title: string;
	alt: string;
	caption: string;
	description: string;
	/** The first part of the MIME type, such as `image`. */
	type: string;
	/** The extension, such as `pdf`. */
	format: string;
	filename: string;
	/** The URL of a small image of the file, or an empty string. */
	image: string;
	/** The URL of a larger one. */
	preview: string;
	/** The width and the height of that, or of the video, when WordPress knows them. */
	previewSize: [ number, number ] | null;
	url: string;
	/** Its page on the site, or else the file. */
	link: string;
	size: string;
	dimensions: string;
	date: string;
	author: string;
	/** The URL of its screen, when the user can edit it. */
	editUrl: string;
	/** For changes, when the user can edit it. */
	nonce: string;
	/** For images that the user and the server can change. */
	imageEditor: { nonce: string; canRestore: boolean } | null;
}

/** What the user can change about a file right in the library. */
export type FileValues = Pick<
	FileData,
	'title' | 'alt' | 'caption' | 'description'
>;

/** What `wp_admin_app_get_upload_settings()` returns. */
export interface UploadSettings {
	url: string;
	/** What the request has next to the file. */
	params: Record< string, string >;
	/** The largest file, in bytes. */
	maxSize: number;
	maxSizeText: string;
	/** The types of images that the server can not make smaller versions of. */
	unsupported: string[];
}

export interface Library {
	kind: 'library';
	/** The layout that the user has chosen. */
	mode: 'grid' | 'list';
	/** The file from the URL. */
	item: FileData | null;
	upload: UploadSettings | null;
	/** Whether the details of a file show next to the library. */
	hasDetails: boolean;
	/** For the search for a post. */
	findNonce: string;
	emptyTrash: boolean;
	/** The number of files per page of each layout, unless the user chose one. */
	perPages: { grid: number; list: number } | null;
	/** Whether plugins can have fields for the details of a file. */
	hasFields: boolean;
}

export interface UploadForm {
	kind: 'upload';
	upload: UploadSettings | null;
}

/** A control of the classic form. */
export interface FormField {
	/** The name of the control. */
	id: string;
	label: string;
	type: 'text' | 'textarea' | 'select' | 'checkbox';
	value: string;
	elements?: { value: string; label: string }[];
}

export interface Fact {
	label: string;
	value: string;
	url?: string | null;
}

export interface FileForm {
	kind: 'file';
	file: FileData;
	fields: FormField[];
	/** What WordPress and plugins say about the file. */
	facts: Fact[];
	delete: { label: string; url: string } | null;
	/** Whether plugins add to the form. */
	hasMore: boolean;
}

/** What `wp_admin_app_read_media()` returns. */
export type Media = Library | UploadForm | FileForm;
