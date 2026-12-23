export interface ScreenData {
	postType: string;
	postId: number;
	editUrl: string;
	listUrl: string;
	titlePlaceholder: string;
	templates: Record< string, string > | null;
	postLock: {
		isLocked: boolean;
		activePostLock?: string;
		user?: { name: string; avatar: string };
	};
	postLockUtils: { nonce: string; unlockNonce: string; ajaxUrl: string };
}

let screenData: ScreenData | undefined;

/**
 * Returns what `wp-admin/includes/post-form.php` prints for this screen.
 */
export function getScreenData(): ScreenData {
	screenData ??= JSON.parse(
		document.getElementById( 'wp-script-module-data-post-form-wp-admin' )!
			.textContent!
	) as ScreenData;
	return screenData;
}
