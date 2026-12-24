'use client';

import { use } from 'react';
import { __ } from '@wordpress/i18n';
import { TabsContext } from '../tabs/context';

export default function NextTab( { blockProps } ) {
	const tabs = use( TabsContext );
	return (
		<button { ...blockProps } type="button" onClick={ tabs?.next }>
			{ __( 'Next' ) } →
		</button>
	);
}
