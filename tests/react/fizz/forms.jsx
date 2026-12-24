import * as React from 'react';
import { useActionState } from 'react';
export const inputs = () => (
	<>
		<input type="text" name="a" value="1" defaultValue="2" onChange={ () => {} } />
		<input defaultValue="2" />
		<input type="checkbox" checked={ false } defaultChecked />
		<input type="checkbox" defaultChecked value={ 0 } />
		<input value={ false } />
		<input value="" name={ 5 } />
		<button value="v" name="n" type="submit">
			x
		</button>
	</>
);
export const selects = () => (
	<>
		<select value="b" onChange={ () => {} }>
			<option value="a">A</option>
			<option value="b">B</option>
			<option>b</option>
		</select>
		<select defaultValue={ [ '1', 2 ] } multiple>
			<option>1</option>
			<optgroup label="g">
				<option value={ 2 }>two</option>
			</optgroup>
			<option>
				{ 'a' }
				{ 1 }
			</option>
		</select>
		<select>
			<option selected>x</option>
		</select>
		<select defaultValue="a1">
			<option>
				{ 'a' }
				{ 1 }
			</option>
		</select>
		<select value={ null }>
			<option value="">n</option>
		</select>
	</>
);
export const textareas = () => (
	<>
		<textarea value="a<b" onChange={ () => {} } />
		<textarea defaultValue={ 5 } />
		<textarea>child</textarea>
		<textarea />
		<textarea value="" />
	</>
);
export const actions = () => (
	<>
		<form action={ () => {} } className="x" method="post">
			<button formAction={ () => {} } name="n">
				x
			</button>
			<input type="submit" formAction={ async () => {} } />
		</form>
		<form action="/x" encType="multipart/form-data" method="post" target="_blank" />
		<button formAction="/y" formMethod="get" formEncType="a" formTarget="t">
			y
		</button>
	</>
);
export const actionsBootstrap = () => ( {
	node: <form action={ () => {} } />,
	options: { bootstrapScripts: [ '/a.js' ], bootstrapScriptContent: 'x("</script>")', nonce: 'abc' },
} );
function serverAction( id, bound = [] ) {
	const f = async () => {};
	f.$$FORM_ACTION = ( prefix ) => {
		const data = new FormData();
		data.append( '$ACTION_REF_' + prefix, '' );
		bound.forEach( ( b, i ) => data.append( `$ACTION_${ prefix }:${ i }`, String( b ) ) );
		return { name: '$ACTION_ID_' + id, method: 'POST', encType: 'multipart/form-data', data };
	};
	f.$$IS_SIGNATURE_EQUAL = ( ref, n ) => ref === id && n === bound.length;
	f.bind = ( self, ...args ) => serverAction( id, [ ...bound, ...args ] );
	return f;
}
export const server = () => (
	<>
		<form action={ serverAction( 'a' ) }>
			<input name="q" />
			<button formAction={ serverAction( 'b', [ 1, '<' ] ) }>x</button>
			<input type="image" formAction={ serverAction( 'c' ) } />
		</form>
	</>
);
function Form() {
	const [ state, action, pending ] = useActionState( serverAction( 'z' ), 'start' );
	return (
		<form action={ action }>
			{ state }
			{ String( pending ) }
		</form>
	);
}
function FormWithLink() {
	const [ state, action ] = useActionState( serverAction( 'z' ), 'start', '/link' );
	return <form action={ action }>{ state }</form>;
}
export const actionState = () => <FormWithLink />;
export const formState = () => ( {
	node: (
		<>
			<FormWithLink />
			<b />
		</>
	),
	options: { formState: [ 'done', 'p/link', 'z', 0 ] },
} );
export const formStateOther = () => ( {
	node: (
		<>
			<FormWithLink />
			<b />
		</>
	),
	options: { formState: [ 'done', 'p/other', 'z', 0 ] },
} );
