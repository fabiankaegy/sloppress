/**
 * Checks if custom CSS needs the nesting of the browser, such as for a media query or a rule in a rule.
 *
 * `processCSSNesting()` splits the CSS at each `&`, which keeps the specificity low. It can only read
 * declarations and one level of rules. Everything else would get lost, or lose its condition.
 *
 * This must do the same as `WP_Theme_JSON::needs_css_nesting()` in PHP.
 *
 * @param css The CSS.
 * @return Whether the browser has to do the nesting.
 */
export function needsCSSNesting( css: string ): boolean {
	// Without comments, and with a placeholder for strings, addresses and escaped characters.
	const code = css.replace(
		/\/\*[\s\S]*?\*\/|"(?:\\[\s\S]|[^"\\\n])*"|'(?:\\[\s\S]|[^'\\\n])*'|url\(\s*[^"'\s)][^)]*\)|\\[\s\S]/gi,
		( found ) => ( found.startsWith( '/*' ) ? '' : '_' )
	);

	// Only what is complete, because it could otherwise end the rule around it.
	let depth = 0;
	for ( const [ brace ] of code.matchAll( /[{}]/g ) ) {
		depth += brace === '{' ? 1 : -1;
		if ( depth < 0 ) {
			return false;
		}
	}
	if ( depth !== 0 || /\/\*|["']/.test( code ) ) {
		return false;
	}

	// An `&` without a rule means nothing.
	if ( code.includes( '&' ) && ! code.includes( '{' ) ) {
		return false;
	}

	return (
		// More than declarations and one level of rules.
		! /^(?:[^&{};]*\{[^&{}]*\}\s*|[^&{}]*)(?:&[^&{}]*\{[^&{}]*\}\s*)*$/.test(
			css
		) ||
		// Such as `@media`, but not `image@2x.png`.
		/(?:^|[\s;{}])@[a-z]/i.test( code ) ||
		// A selector in front of the `&`, such as `.is-dark &`.
		/(?:^|[;}])[^:;{}&]*[^:;{}&\s][^:;{}&]*&/.test( code )
	);
}
