declare module 'node:fs' {
	export interface Dirent {
		name: string;
		isDirectory: () => boolean;
	}
	export function readdirSync(
		path: string | URL,
		options: { withFileTypes: true }
	): Dirent[];
	export function readFileSync(
		path: string | URL,
		encoding: 'utf8'
	): string;
}

declare module 'node:path' {
	export function join( ...paths: string[] ): string;
}

declare module 'node:url' {
	export function fileURLToPath( url: string | URL ): string;
}
