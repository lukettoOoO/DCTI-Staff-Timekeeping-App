/**
 * Type declaration file for Vue components.
 * It tells the TypeScript compiler how to resolve and type import statements ending with `.vue` (Vue Single File Components),
 * preventing compilation errors when importing `.vue` files inside `.ts` files.
 */
declare module '*.vue' {
	// "declare module" is a TypeScript feature that allows the Nextcloud frontend to understand that a module named '*.vue' exists and that its type is DefineComponent.
	import type { DefineComponent } from 'vue' // imports the DefineComponent type from the vue library
	const component: DefineComponent<Record<string, unknown>, Record<string, unknown>, unknown> // defines the component type
	export default component // exports the component type
}
