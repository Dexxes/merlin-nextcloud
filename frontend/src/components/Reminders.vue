<template>
	<div class="reminders">
		<h2 class="reminders__title">{{ t('merlin', 'Reminders') }}</h2>

		<NcLoadingIcon v-if="loading" :size="32" />
		<NcEmptyContent v-else-if="!upcoming.length" :name="t('merlin', 'No upcoming reminders')">
			<template #icon>
				<BellOutline />
			</template>
		</NcEmptyContent>
		<ul v-else class="reminders__list">
			<li v-for="reminder in upcoming" :key="reminder.articleId" class="reminders__item">
				<button type="button" class="reminders__open" @click="open(reminder)">
					<span class="reminders__name">{{ reminder.title || reminder.url }}</span>
					<span class="reminders__date">
						<strong v-if="isDue(reminder)" class="reminders__due">{{ t('merlin', 'Due') }}</strong>
						{{ format(reminder.remindAt) }}
					</span>
				</button>
				<template v-if="isDue(reminder)">
					<NcButton variant="secondary" @click="open(reminder)">
						{{ t('merlin', 'Open') }}
					</NcButton>
					<NcButton variant="tertiary" @click="remove(reminder)">
						{{ t('merlin', 'Dismiss') }}
					</NcButton>
				</template>
				<NcButton v-else
					variant="tertiary"
					:aria-label="t('merlin', 'Remove reminder')"
					:title="t('merlin', 'Remove reminder')"
					@click="remove(reminder)">
					<template #icon>
						<Close :size="20" />
					</template>
				</NcButton>
			</li>
		</ul>
	</div>
</template>

<script>
import { NcButton, NcEmptyContent, NcLoadingIcon } from '@nextcloud/vue'
import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import Close from 'vue-material-design-icons/Close.vue'
import { getArticle } from '../api/articles.js'
import { deleteReminder, listReminders } from '../api/reminders'
import { showError } from '../platform/index.js'

/** So lange nach dem Termin ist eine Erinnerung noch zu sehen. */
const LIFETIME_MS = 60 * 60 * 1000

export default {
	name: 'Reminders',

	components: { NcButton, NcEmptyContent, NcLoadingIcon, BellOutline, Close },

	emits: ['open-article'],

	data() {
		return {
			loading: true,
			upcoming: [],
		}
	},

	async mounted() {
		try {
			this.upcoming = (await listReminders())
				.filter(r => r.remindAt * 1000 > Date.now() - LIFETIME_MS)
				.sort((a, b) => a.remindAt - b.remindAt)
		} catch (error) {
			console.error('Failed to load reminders:', error)
		} finally {
			this.loading = false
		}
	},

	methods: {
		format(seconds) {
			return new Date(seconds * 1000).toLocaleString(undefined, {
				weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit',
			})
		},

		isDue(reminder) {
			return reminder.remindAt * 1000 <= Date.now()
		},

		/** Öffnen erledigt eine fällige Erinnerung auch auf den anderen Geräten. */
		async open(reminder) {
			try {
				this.$emit('open-article', await getArticle(reminder.articleId))
				if (this.isDue(reminder)) {
					await this.remove(reminder)
				}
			} catch (error) {
				console.error('Failed to open article of a reminder:', error)
				showError(this.t('merlin', 'The article could not be opened'))
			}
		},

		async remove(reminder) {
			try {
				await deleteReminder(reminder.articleId, reminder.remindAt)
				this.upcoming = this.upcoming.filter(r => r.articleId !== reminder.articleId)
			} catch (error) {
				console.error('Failed to remove reminder:', error)
			}
		},
	},
}
</script>

<style scoped>
.reminders {
	box-sizing: border-box;
	width: 100%;
	max-width: 760px;
	height: 100%;
	margin: 0 auto;
	padding: 48px 16px 24px;
	overflow-y: auto;
}

.reminders__title {
	margin: 0 0 16px;
}

.reminders__list {
	list-style: none;
	margin: 0;
	padding: 0;
}

.reminders__item {
	display: flex;
	align-items: center;
	gap: 8px;
	border-bottom: 1px solid var(--color-border);
}

.reminders__open {
	display: flex;
	flex: 1;
	flex-direction: column;
	align-items: flex-start;
	min-width: 0;
	height: auto;
	margin: 0;
	padding: 10px 8px;
	border: none;
	background: transparent;
	font: inherit;
	text-align: start;
	cursor: pointer;
}

.reminders__open:hover,
.reminders__open:focus-visible {
	background: var(--color-background-hover);
}

.reminders__name {
	max-width: 100%;
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
	font-weight: bold;
}

.reminders__date {
	color: var(--color-text-maxcontrast);
}

.reminders__due {
	color: var(--color-main-text);
	margin-inline-end: 6px;
}
</style>
