/**
 * A text of WordPress that has links in it.
 *
 * @param props
 * @param props.html      The HTML, which WordPress printed.
 * @param props.className The class of the element.
 */
export function HtmlText( {
	html,
	className,
}: {
	html: string;
	className?: string;
} ) {
	return (
		<p
			className={ className }
			dangerouslySetInnerHTML={ { __html: html } }
		/>
	);
}
