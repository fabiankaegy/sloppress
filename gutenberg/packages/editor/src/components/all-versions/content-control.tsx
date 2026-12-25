import { ComboboxControl as WCComboboxControl } from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useDebounce } from '@wordpress/compose';
import { useMemo, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import type { PostContent } from './get-versions';

type Content = PostContent & { title: string };

/**
 * Chooses the post whose data the component shows, of any post type.
 *
 * @param props
 * @param props.value    The post.
 * @param props.onChange Called with another one.
 */
export default function ContentControl( {
	value,
	onChange,
}: {
	value?: Content;
	onChange: ( content: Content ) => void;
} ) {
	const [ search, setSearch ] = useState( '' );
	const setSearchLater = useDebounce( setSearch, 250 );
	const posts = useSelect(
		( select ) => {
			const { getEntityRecords, getPostTypes } = select( coreStore );
			const types = (
				getPostTypes( { per_page: -1 } ) as
					| {
							slug: string;
							viewable: boolean;
							supports?: Record< string, unknown >;
					  }[]
					| null
			 )?.filter(
				( { slug, viewable, supports } ) =>
					viewable && supports?.title && slug !== 'attachment'
			);
			return types?.map( ( { slug } ) => ( {
				postType: slug,
				records: getEntityRecords( 'postType', slug, {
					per_page: 10,
					status: 'publish',
					search: search || undefined,
					_fields: 'id,title',
				} ) as { id: number; title?: { rendered?: string } }[] | null,
			} ) );
		},
		[ search ]
	);
	const options = useMemo( () => {
		const found = new Map< string, Content >();
		const add = ( content: Content ) =>
			found.set( `${ content.postType } ${ content.id }`, content );
		if ( value ) {
			add( value );
		}
		posts?.forEach( ( { postType, records } ) =>
			records?.forEach( ( { id, title } ) =>
				add( {
					id,
					postType,
					title:
						decodeEntities( title?.rendered ?? '' ) ||
						__( '(no title)' ),
				} )
			)
		);
		return found;
	}, [ posts, value ] );

	return (
		<WCComboboxControl
			__next40pxDefaultSize
			className="editor-all-versions__content"
			label={ __( 'Content of' ) }
			hideLabelFromVision
			allowReset={ false }
			value={ value && `${ value.postType } ${ value.id }` }
			options={ [ ...options ].map( ( [ key, { title } ] ) => ( {
				value: key,
				label: title,
			} ) ) }
			onFilterValueChange={ setSearchLater }
			onChange={ ( key ) => {
				const next = options.get( key ?? '' );
				if ( next ) {
					onChange( next );
				}
			} }
		/>
	);
}
