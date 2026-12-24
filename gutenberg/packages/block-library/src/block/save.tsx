import type { BlockSaveProps } from '@wordpress/blocks';
import { RawHTML } from '@wordpress/element';
import type { BlockAttributes } from './types';

export default function save( {
	attributes: { slots },
}: BlockSaveProps< BlockAttributes > ) {
	return slots ? <RawHTML>{ slots }</RawHTML> : null;
}
