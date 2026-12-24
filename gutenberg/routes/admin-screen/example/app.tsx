import * as serverFunctions from './actions';
import { ExampleScreen } from './example-screen';
import type { ExampleData } from './types';

/**
 * The example of the guide in `README.md`. This part runs on the server only.
 *
 * @param props
 * @param props.screen What the `data` function of the screen returned, in PHP.
 */
export function Example( { screen }: { screen: ExampleData } ) {
	return (
		<ExampleScreen
			screen={ screen }
			serverFunctions={ { ...serverFunctions } }
		/>
	);
}
