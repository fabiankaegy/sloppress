interface PriceProps {
	amount: number;
	currency: 'EUR' | 'USD' | 'GBP';
	/** How often people pay it. */
	interval?: 'month' | 'year';
	/** For a price that was higher before. */
	isCrossedOut?: boolean;
}

/** A price, as people write it in their country. */
export function Price( { amount, currency, interval, isCrossedOut = false }: PriceProps ) {
	const text = new Intl.NumberFormat( 'en', { style: 'currency', currency } ).format( amount );
	const Element = isCrossedOut ? 's' : 'span';
	return (
		<Element style={ { font: '600 var(--wp--preset--font-size--x-large) var(--wp--preset--font-family--manrope)' } }>
			{ text }
			{ interval && <small style={ { fontWeight: 400 } }> per { interval }</small> }
		</Element>
	);
}
