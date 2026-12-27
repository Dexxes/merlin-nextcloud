<!-- Tab-Leiste der Verwaltung und der Einstellungen. -->
<template>
	<div class="tabs" role="tablist">
		<button v-for="item in tabs"
			:key="item.id"
			type="button"
			role="tab"
			:aria-selected="modelValue === item.id"
			:class="['tab', { 'tab--active': modelValue === item.id }]"
			@click="$emit('update:modelValue', item.id)">
			<component :is="item.icon" :size="18" />
			{{ item.label }}
		</button>
	</div>
</template>

<script>
export default {
	name: 'TabBar',

	props: {
		/** @type {Array<{id: string, label: string, icon: object}>} */
		tabs: { type: Array, required: true },
		modelValue: { type: String, required: true },
	},

	emits: ['update:modelValue'],
}
</script>

<style scoped>
.tabs { display: flex; gap: 4px; overflow-x: auto; margin-bottom: 20px; border-bottom: 1px solid var(--color-border); }
.tab {
	display: flex;
	flex: none;
	align-items: center;
	gap: 8px;
	margin: 0;
	padding: 10px 16px;
	white-space: nowrap;
	font-weight: 500;
	color: var(--color-text-lighter);
	background: transparent;
	border: 0;
	border-bottom: 2px solid transparent;
	border-radius: 0;
}
/* Nextclouds Knopfstile hinterlegen Hover und Fokus sonst grau mit dunklem Rand. */
.tab:hover, .tab:focus, .tab:active { background: var(--color-background-hover) !important; }
.tab:not(.tab--active):hover, .tab:not(.tab--active):focus, .tab:not(.tab--active):active { border-bottom-color: transparent !important; }
.tab--active:hover, .tab--active:focus, .tab--active:active { border-bottom-color: var(--color-primary-element) !important; }
.tab--active { color: var(--color-primary-element); border-bottom-color: var(--color-primary-element); }

@media (max-width: 720px) {
	.tab { padding: 10px 6px; gap: 6px; font-size: 14px; }
}
</style>
