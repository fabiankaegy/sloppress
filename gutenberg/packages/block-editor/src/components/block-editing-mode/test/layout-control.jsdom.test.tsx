import { expect, test } from 'vitest';
import { render, screen } from '@testing-library/react';
import { AlignmentControl } from '../../alignment-control';
import HeadingLevelDropdown from '../../block-heading-level-dropdown';
import {
	BlockEditContextProvider,
	blockEditingModeKey,
} from '../../block-edit/context';
import type { BlockEditingMode } from '..';

test.each( [
	{ mode: 'default', count: 2 },
	{ mode: 'contentOnly', count: 0 },
] as { mode: BlockEditingMode; count: number }[] )(
	'shows $count layout controls in the $mode mode',
	( { mode, count } ) => {
		render(
			<BlockEditContextProvider
				value={ {
					name: 'test/block',
					isSelected: true,
					clientId: 'a',
					[ blockEditingModeKey ]: mode,
				} }
			>
				<AlignmentControl value="left" onChange={ () => {} } />
				<HeadingLevelDropdown value={ 2 } onChange={ () => {} } />
			</BlockEditContextProvider>
		);
		expect( screen.queryAllByRole( 'button' ) ).toHaveLength( count );
	}
);
