<template>
	<NcDialog
		:name="t('merlin', 'Reminder')"
		:open="true"
		@close="$emit('close')">
		<div class="reminder-dialog">
			<p v-if="current" class="reminder-current">
				{{ t('merlin', 'Reminder on {date}', { date: format(current) }) }}
			</p>

			<label v-for="choice in choices" :key="choice.id" class="reminder-choice">
				<input v-model="selected" type="radio" :value="choice.id">
				<span class="reminder-choice__label">{{ labels[choice.id] }}</span>
				<span class="reminder-choice__date">{{ format(choice.date) }}</span>
			</label>
			<label class="reminder-choice">
				<input v-model="selected" type="radio" value="custom">
				<span class="reminder-choice__label">{{ t('merlin', 'Pick date and time') }}</span>
			</label>
			<input
				v-if="selected === 'custom'"
				v-model="custom"
				type="datetime-local"
				class="reminder-input"
				:aria-label="t('merlin', 'Pick date and time')">

			<p v-if="isPast && !isPreset" class="reminder-hint" role="status">
				{{ t('merlin', 'That time has passed') }}
			</p>
			<p v-else-if="isSoon && !isPreset" class="reminder-hint" role="status">
				{{ t('merlin', 'That is less than 30 minutes from now. Your other devices may not sync in time and then will not remind you.') }}
			</p>
			<p class="reminder-note">
				{{ t('merlin', 'Your apps and browser extensions remind you. This web page does not notify you itself.') }}
			</p>

			<div class="dialog-actions">
				<NcButton v-if="current" variant="tertiary" :disabled="busy" @click="remove">
					{{ t('merlin', 'Remove reminder') }}
				</NcButton>
				<NcButton variant="primary" :disabled="busy || !date || isPast" @click="save">
					{{ t('merlin', 'Save reminder') }}
				</NcButton>
			</div>
		</div>
	</NcDialog>
</template>

<script>
import { NcButton, NcDialog } from '@nextcloud/vue'
import { mapState } from 'vuex'
import { showError, showSuccess } from '../platform/index.js'
import { deleteReminder, listReminders, setReminder } from '../api/reminders'
import { quickReminderChoices, SYNC_HINT_MS } from '../reminder-times'

/** Ortszeit im Format des `datetime-local`-Felds. */
function toInputValue(date) {
	const pad = number => String(number).padStart(2, '0')
	return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`
}

export default {
	name: 'ReminderDialog',

	components: { NcButton, NcDialog },

	props: {
		articleId: {
			type: Number,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return {
			now: new Date(),
			current: null,
			selected: null,
			custom: '',
			// Die Voreinstellung von „Eigener Zeitpunkt“: der Moment des Auswählens.
			preset: '',
			busy: false,
		}
	},

	computed: {
		...mapState(['settings']),

		choices() {
			return quickReminderChoices(this.settings, this.now)
		},

		labels() {
			return {
				tonight: this.t('merlin', 'This evening'),
				tomorrow: this.t('merlin', 'Tomorrow'),
				weekend: this.t('merlin', 'Weekend'),
				nextWeek: this.t('merlin', 'Next week'),
			}
		},

		date() {
			if (this.selected === 'custom') {
				const date = new Date(this.custom)
				return Number.isNaN(date.getTime()) ? null : date
			}
			return this.choices.find(choice => choice.id === this.selected)?.date ?? null
		},

		/** Noch die Voreinstellung: kein Hinweis, dass die Zeit vorbei ist. */
		isPreset() {
			return this.selected === 'custom' && this.custom === this.preset
		},

		isPast() {
			return !!this.date && this.date <= this.now
		},

		isSoon() {
			return !!this.date && this.date - this.now < SYNC_HINT_MS
		},
	},

	watch: {
		// Beim Ändern neu messen: der Dialog kann lange offen gestanden haben.
		selected(value) {
			this.now = new Date()
			if (value === 'custom' && this.custom === this.preset) {
				this.custom = this.preset = toInputValue(this.now)
			}
		},
		custom() { this.now = new Date() },
	},

	async mounted() {
		try {
			const reminder = (await listReminders()).find(r => r.articleId === this.articleId)
			if (reminder && reminder.remindAt * 1000 > Date.now()) {
				this.current = new Date(reminder.remindAt * 1000)
			}
		} catch (error) {
			console.error('Failed to load reminders:', error)
		}
	},

	methods: {
		format(date) {
			return date.toLocaleString(undefined, {
				weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
			})
		},

		async save() {
			this.busy = true
			try {
				await setReminder(this.articleId, Math.floor(this.date.getTime() / 1000))
				showSuccess(this.t('merlin', 'Reminder saved'))
				this.$emit('close')
			} catch (error) {
				console.error('Failed to save reminder:', error)
				showError(this.t('merlin', 'The reminder could not be saved'))
				this.busy = false
			}
		},

		async remove() {
			this.busy = true
			try {
				await deleteReminder(this.articleId)
				showSuccess(this.t('merlin', 'Reminder removed'))
				this.$emit('close')
			} catch (error) {
				console.error('Failed to remove reminder:', error)
				showError(this.t('merlin', 'The reminder could not be saved'))
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
.reminder-dialog {
	display: flex;
	flex-direction: column;
	gap: 8px;
	padding-bottom: 12px;
}

.reminder-choice {
	display: flex;
	align-items: center;
	gap: 8px;
	cursor: pointer;
}

.reminder-choice__label {
	flex: 1;
}

.reminder-choice__date,
.reminder-note {
	color: var(--color-text-maxcontrast);
}

.reminder-input {
	width: 100%;
}

.reminder-hint {
	color: var(--color-warning-text, var(--color-warning));
}

.dialog-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-top: 8px;
}
</style>
