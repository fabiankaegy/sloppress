/** A file of the library. See `wp_admin_app_get_media_items()` in core. */
export interface MediaData {
	/** The first part of the MIME type, such as `image`. */
	type: string;
	/** The extension of the file, such as `pdf`. */
	format: string;
	filename: string;
	/** The URL of a small image, or an empty string. */
	image: string;
	size: string;
	url: string;
}
