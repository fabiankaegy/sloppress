// The PHP functions of the example. They are in `tests/e2e/assets/admin-app-example.php`.

declare module 'wordpress' {
	export function example_add_note( nonce: string, text: string ): void;
	export function example_remove_note( nonce: string, id: string ): void;
}
