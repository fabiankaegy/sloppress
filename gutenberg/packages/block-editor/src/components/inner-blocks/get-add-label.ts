/**
 * Writes a label such as "Add Plan" in sentence case: "Add plan". Names of patterns and
 * items stay as they are when they have more capitals, because these can be proper names,
 * such as "FAQ" or "Team Berlin". In titles of blocks, such as "List Item", they are not.
 *
 * Other languages have their own rules, so only labels that are not translated change.
 *
 * @param label        The label.
 * @param isBlockTitle Whether it has the title of a block.
 *
 * @return The label in sentence case.
 */
export default function getAddLabel( label: string, isBlockTitle = false ) {
	const [ , name ] = label.match( /^Add (.+)$/u ) ?? [];
	if ( ! name ) {
		return label;
	}
	const capitals = isBlockTitle
		? /(?<!\S)\p{Lu}\p{Ll}+(?!\S)/gu
		: /^\p{Lu}(?=\P{Lu}*$)/u;
	return `Add ${ name.replace( capitals, ( text ) => text.toLowerCase() ) }`;
}
