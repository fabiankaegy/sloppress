import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { Link, Spinner, Text } from '@wordpress/ui';
import type { FactPlace } from './types';

/**
 * The places that use a fact.
 *
 * @param props
 * @param props.factKey   The key of the fact.
 * @param props.getPlaces Gets the places of a fact from the server.
 */
export function FactPlaces( {
	factKey,
	getPlaces,
}: {
	factKey: string;
	getPlaces: ( key: string ) => Promise< FactPlace[] >;
} ) {
	const [ places, setPlaces ] = useState< FactPlace[] | 'failed' >();
	useEffect( () => {
		let isCurrent = true;
		getPlaces( factKey ).then(
			( result ) => isCurrent && setPlaces( result ),
			() => isCurrent && setPlaces( 'failed' )
		);
		return () => {
			isCurrent = false;
		};
	}, [ factKey, getPlaces ] );

	if ( ! places ) {
		return <Spinner />;
	}
	if ( places === 'failed' ) {
		return (
			<Text>{ __( 'The places could not be loaded. Try again.' ) }</Text>
		);
	}
	return (
		<ul className="admin-app__site-fact-places">
			{ places.map( ( { id, title, type, url } ) => (
				<li key={ id }>
					{ url ? (
						<Link href={ url }>
							{ title || __( '(no title)' ) }
						</Link>
					) : (
						title || __( '(no title)' )
					) }{ ' ' }
					<Text
						variant="body-sm"
						className="admin-app__site-fact-quiet"
					>
						{ type }
					</Text>
				</li>
			) ) }
		</ul>
	);
}
