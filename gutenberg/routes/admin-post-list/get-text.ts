/**
 * Returns the text of markup.
 *
 * @param html The markup.
 */
export function getText( html: string ) {
	const template = document.createElement( 'template' );
	template.innerHTML = html;
	return template.content.textContent?.trim() ?? '';
}
