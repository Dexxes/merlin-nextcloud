<template>
	<div class="genios-picker">
		<input
			v-model="query"
			type="search"
			class="genios-picker__search"
			:placeholder="t('merlin', 'Search library or city')"
			:aria-label="t('merlin', 'Search library or city')">
		<ul class="genios-picker__list">
			<li v-for="library in matches" :key="library.id">
				<label class="genios-picker__row">
					<input
						type="checkbox"
						:checked="selected.includes(library.id)"
						@change="toggle(library.id)">
					<span>{{ library.name }}</span>
				</label>
			</li>
		</ul>
		<p v-if="!matches.length" class="genios-picker__empty">
			{{ t('merlin', 'No library found.') }}
		</p>
	</div>
</template>

<script>
import { mapState } from 'vuex'

/** Bibliotheken mit GENIOS eBib zum Anhaken; die angehakten stehen oben. */
export default {
	name: 'GeniosLibraryPicker',

	props: {
		selected: { type: Array, required: true },
	},

	emits: ['change'],

	data() {
		return {
			query: '',
			// Beim Öffnen Angehaktes steht oben. Fest, damit beim Anklicken
			// keine Zeile unter dem Mauszeiger wegspringt.
			pinned: [...this.selected],
		}
	},

	computed: {
		...mapState(['geniosLibraries']),

		matches() {
			const needle = this.query.trim().toLowerCase()
			const found = this.geniosLibraries.filter(l => l.name.toLowerCase().includes(needle))
			return [
				...found.filter(l => this.pinned.includes(l.id)),
				...found.filter(l => !this.pinned.includes(l.id)),
			]
		},
	},

	methods: {
		toggle(id) {
			this.$emit('change', this.selected.includes(id)
				? this.selected.filter(other => other !== id)
				: [...this.selected, id])
		},
	},
}
</script>

<style scoped>
.genios-picker__search {
	width: 100%;
	margin-bottom: 8px;
}

.genios-picker__list {
	max-height: 260px;
	overflow-y: auto;
	margin: 0;
	padding: 0;
	list-style: none;
}

.genios-picker__row {
	display: flex;
	align-items: center;
	gap: 8px;
	padding: 4px 0;
	cursor: pointer;
}

.genios-picker__row input {
	flex-shrink: 0;
	min-height: 0;
	margin: 0;
}

.genios-picker__empty {
	color: var(--color-text-maxcontrast);
}
</style>
