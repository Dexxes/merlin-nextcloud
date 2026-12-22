/**
 * Works around https://github.com/nextcloud-libraries/nextcloud-vue/issues/9320:
 * since @nextcloud/vue 9.15.0, NcAppNavigationItem without `to` no longer
 * re-renders (sidebar counters stay at 0, the active entry is not updated).
 * The build swaps the broken NcVNodes component for ./NcVNodes.js.
 *
 * Once a release fixes the issue, delete this folder and its use in the two
 * Vite configs. If an update renames the broken file, the build fails here.
 */
import { fileURLToPath } from 'node:url'

const BROKEN = /\/NcVNodes\.vue_vue_type_script_setup_true_lang\.mjs$/
const REPLACEMENT = fileURLToPath(new URL('./NcVNodes.js', import.meta.url))

export function ncVNodesFix() {
	let applied = false
	return {
		name: 'merlin:nc-vnodes-fix',
		enforce: 'pre',
		resolveId(source) {
			if (!BROKEN.test(source)) {
				return null
			}
			applied = true
			return REPLACEMENT
		},
		buildEnd(error) {
			if (!error && !applied) {
				this.error('NcVNodes of @nextcloud/vue was not found. Check whether issue 9320 is fixed and remove frontend/nc-vue-fix/.')
			}
		},
	}
}
