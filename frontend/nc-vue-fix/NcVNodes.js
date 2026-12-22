/**
 * Replacement for NcVNodes of @nextcloud/vue 9.15.0 (see ./plugin.mjs).
 *
 * A plain render function re-runs when the parent passes new slot content.
 * A single vnode is returned as such, so that attributes still reach it.
 */
import { defineComponent } from 'vue'

const NcVNodes = defineComponent({
	name: 'NcVNodes',
	props: {
		vnodes: {
			type: [Array, Object],
			default: null,
		},
	},
	render() {
		const vnodes = this.vnodes || this.$slots.default?.({})
		return Array.isArray(vnodes) && vnodes.length === 1 ? vnodes[0] : vnodes
	},
})

export { NcVNodes as _ }
