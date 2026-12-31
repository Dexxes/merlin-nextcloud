<template>
	<!-- Die eine Suchleiste der App: Artikelliste und Schlagwort-Filter. -->
	<label class="search-field">
		<Magnify :size="16" class="search-field-icon" />
		<input
			:value="modelValue"
			type="text"
			class="search-field-input"
			:placeholder="label"
			:aria-label="label"
			@input="$emit('update:modelValue', $event.target.value)"
			@keydown.escape="$emit('update:modelValue', '')">
		<button
			v-if="modelValue"
			type="button"
			class="search-field-clear"
			:aria-label="t('merlin', 'Clear search')"
			@click.prevent="$emit('update:modelValue', '')">
			<Close :size="14" />
		</button>
	</label>
</template>

<script>
import Close from 'vue-material-design-icons/Close.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'

export default {
	name: 'SearchField',

	components: { Close, Magnify },

	props: {
		modelValue: { type: String, required: true },
		label: { type: String, required: true },
	},

	emits: ['update:modelValue'],
}
</script>

<style scoped>
.search-field {
	display: flex;
	align-items: center;
	gap: 8px;
	height: 36px;
	padding: 0 12px;
	border-radius: var(--border-radius-pill, 999px);
	background: color-mix(in srgb, var(--color-main-text) 7%, transparent);
	border: 1px solid transparent;
	color: var(--color-text-maxcontrast);
	transition: color 120ms, border-color 120ms;
}

.search-field:focus-within {
	color: var(--color-main-text);
	border-color: var(--color-primary-element);
}

.search-field-icon {
	flex-shrink: 0;
}

/* Nextcloud (und das Standalone-Theme) geben jedem Textfeld Rahmen, Fläche
   und Höhe, mit höherer Spezifität als eine Klasse. Hier ist die Pille das
   Feld, deshalb !important. */
.search-field-input {
	flex: 1;
	min-width: 0;
	height: 100% !important;
	min-height: 0 !important;
	margin: 0 !important;
	padding: 0 !important;
	border: none !important;
	border-radius: 0 !important;
	outline: none !important;
	box-shadow: none !important;
	background: transparent !important;
	color: inherit !important;
	font-family: inherit;
	font-size: 14px;
}

.search-field-clear {
	display: inline-flex;
	flex-shrink: 0;
	align-items: center;
	justify-content: center;
	min-height: 0 !important;
	width: auto !important;
	margin: 0 !important;
	padding: 0 !important;
	border: none !important;
	background: transparent !important;
	color: var(--color-text-maxcontrast) !important;
	cursor: pointer;
}

.search-field-clear:hover,
.search-field-clear:focus-visible {
	color: var(--color-main-text) !important;
}
</style>
