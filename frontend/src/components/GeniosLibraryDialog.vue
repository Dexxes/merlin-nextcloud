<template>
	<NcDialog
		:name="t('merlin', 'Do you have a library card?')"
		:open="true"
		@close="close">
		<p class="genios-dialog__text">
			{{ t('merlin', 'With the Genios database, libraries give access to press articles that are otherwise restricted by a paywall.') }}
		</p>
		<GeniosLibraryPicker :selected="selected" @change="selected = $event" />

		<template #actions>
			<NcButton @click="close">
				{{ t('merlin', 'Skip') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!selected.length" @click="save">
				{{ t('merlin', 'Save') }}
			</NcButton>
		</template>
	</NcDialog>
</template>

<script>
import { mapActions } from 'vuex'
import { NcButton, NcDialog } from '@nextcloud/vue'
import GeniosLibraryPicker from './GeniosLibraryPicker.vue'

/**
 * Einmalige Frage nach dem Bibliotheksausweis beim Öffnen der App (Gegenstück
 * zum Schritt der App-Tour in iOS). Jedes Schließen vermerkt geniosAsked.
 */
export default {
	name: 'GeniosLibraryDialog',

	components: { NcButton, NcDialog, GeniosLibraryPicker },

	emits: ['close'],

	data() {
		return { selected: [] }
	},

	methods: {
		...mapActions(['saveGeniosLibraries']),

		close() {
			this.saveGeniosLibraries(null)
			this.$emit('close')
		},

		save() {
			this.saveGeniosLibraries(this.selected)
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.genios-dialog__text {
	margin-bottom: 12px;
}
</style>
