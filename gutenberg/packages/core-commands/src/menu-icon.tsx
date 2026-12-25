/**
 * The icon of a menu, in the color of the text around it.
 *
 * @param props
 * @param props.icon The markup of an SVG, a class of Dashicons, or an address.
 */
export function MenuIcon( { icon }: { icon: string } ) {
	if ( icon.startsWith( 'dashicons-' ) ) {
		return <span className={ `dashicons ${ icon }` } aria-hidden />;
	}
	const isMarkup = icon.startsWith( '<' );
	if ( ! isMarkup && ! icon.startsWith( 'data:image/svg' ) ) {
		return <img className="commands-menu-icon" src={ icon } alt="" />;
	}
	// The menu gives an SVG the color of its text too, whatever color a plugin has in it.
	const url = isMarkup
		? `data:image/svg+xml,${ encodeURIComponent( icon ) }`
		: icon;
	return (
		<span
			className="commands-menu-icon is-mask"
			style={ {
				maskImage: `url("${ url }")`,
				// The menu has 20 pixels for the icons of plugins.
				maskSize: isMarkup ? '24px' : '20px',
			} }
			aria-hidden
		/>
	);
}
