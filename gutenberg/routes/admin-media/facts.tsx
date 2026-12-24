import type { Fact } from './types';

/**
 * What there is to know about a file.
 *
 * @param props
 * @param props.facts The facts. Those without a value do not show.
 */
export function Facts( { facts }: { facts: Fact[] } ) {
	return (
		<dl className="admin-app__file-facts">
			{ facts
				.filter( ( { value } ) => value )
				.map( ( { label, value, url } ) => (
					<div key={ label }>
						<dt>{ label }</dt>
						<dd>{ url ? <a href={ url }>{ value }</a> : value }</dd>
					</div>
				) ) }
		</dl>
	);
}
