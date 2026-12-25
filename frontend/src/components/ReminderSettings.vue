<template>
	<section class="section">
		<header class="section__head">
			<span class="section__icon"><BellOutline :size="18" /></span>
			<div>
				<h2 class="section__title">{{ t('merlin', 'Reminders') }}</h2>
				<p class="section__desc">{{ t('merlin', 'Times of the quick choices (on all devices) and upcoming reminders.') }}</p>
			</div>
		</header>

		<div v-for="field in fields" :key="field.key" class="field">
			<div class="field__label">{{ field.label }}</div>
			<div class="field__control">
				<input
					type="time"
					:aria-label="field.label"
					:value="times[field.key] || defaults[field.key]"
					@change="$event.target.value && $emit('change', field.key, $event.target.value)">
			</div>
		</div>

		<div class="field">
			<div class="field__label">{{ t('merlin', 'Upcoming reminders') }}</div>
			<div class="field__control">
				<p v-if="!upcoming.length">{{ t('merlin', 'No upcoming reminders') }}</p>
				<ul v-else class="reminder-list">
					<li v-for="reminder in upcoming" :key="reminder.articleId" class="reminder-list__item">
						<a :href="reminder.url" target="_blank" rel="noopener noreferrer">{{ reminder.title || reminder.url }}</a>
						<span class="reminder-list__date">{{ format(reminder.remindAt) }}</span>
						<NcButton variant="tertiary" :aria-label="t('merlin', 'Remove reminder')" :title="t('merlin', 'Remove reminder')" @click="remove(reminder)">
							<template #icon>
								<Close :size="16" />
							</template>
						</NcButton>
					</li>
				</ul>
			</div>
		</div>
	</section>
</template>

<script>
import { NcButton } from '@nextcloud/vue'
import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import { deleteReminder, listReminders } from '../api/reminders'
import { REMINDER_TIME_DEFAULTS } from '../reminder-times'

export default {
	name: 'ReminderSettings',

	components: { NcButton, BellOutline, Close },

	props: {
		/** Die reminder…Time-Einstellungen */
		times: {
			type: Object,
			required: true,
		},
	},

	emits: ['change'],

	data() {
		return {
			defaults: REMINDER_TIME_DEFAULTS,
			upcoming: [],
		}
	},

	computed: {
		fields() {
			return [
				{ key: 'reminderEveningTime', label: this.t('merlin', 'Time for “This evening”') },
				{ key: 'reminderMorningTime', label: this.t('merlin', 'Time for “Tomorrow”') },
				{ key: 'reminderWeekendTime', label: this.t('merlin', 'Time for “Weekend” (Saturday)') },
				{ key: 'reminderNextWeekTime', label: this.t('merlin', 'Time for “Next week” (Monday)') },
			]
		},
	},

	async mounted() {
		try {
			this.upcoming = (await listReminders()).filter(r => r.remindAt * 1000 > Date.now())
		} catch (error) {
			console.error('Failed to load reminders:', error)
		}
	},

	methods: {
		format(seconds) {
			return new Date(seconds * 1000).toLocaleString(undefined, {
				weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
			})
		},

		async remove(reminder) {
			try {
				await deleteReminder(reminder.articleId)
				this.upcoming = this.upcoming.filter(r => r.articleId !== reminder.articleId)
			} catch (error) {
				console.error('Failed to remove reminder:', error)
			}
		},
	},
}
</script>
