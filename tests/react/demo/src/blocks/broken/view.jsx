/** Shows what people see when a component fails on the server. */
export default function Broken() {
	throw new Error( 'Nobody can render this.' );
}
