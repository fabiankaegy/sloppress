# Runs

Starts and watches work of WordPress that can take longer than a request, such as an answer of an AI model or an import. The PHP side is in `wp-includes/runs.php`.

```js
import { startRun, watchRun } from '@wordpress/runs';

const { id } = await startRun( 'my-plugin/import', { url } );
const run = await watchRun( id, {
	onEvent: ( { type, data } ) => type === 'text' && append( data.text ),
	onChange: ( { state, questions, ahead } ) => show( state, questions, ahead ),
} );
```

-   **Nothing is lost.** The site keeps a log with numbers. After a reload, call `watchRun()` with the same ID, and it gets everything again, or what is new with `after`.
-   **Live where the host allows it.** There is only one function. It finds out if events arrive as they happen, and otherwise asks every second.
-   **Closing the tab does not stop the work.** `cancelRun()` does. `signal` only stops watching.
-   A run can wait for an answer: `questions` has it, and `answerRun()` sends it.
