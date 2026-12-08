import { createAppConfig } from '@nextcloud/vite-config'
import { join, resolve } from 'path'

export default createAppConfig(
	{
		main: resolve(join('src', 'main.ts')),
	},
	{
		createEmptyCSSEntryPoints: true,
		extractLicenseInformation: {},
		config: (env) => ({
			build: {
				sourcemap: env.mode === 'development',
			},
		}),
	},
)
