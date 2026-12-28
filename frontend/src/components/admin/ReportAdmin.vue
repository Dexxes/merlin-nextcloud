<!--
	Verwaltung: wohin „Fehlerhaft dargestellten Artikel melden“ geht (an die
	Merlin-Entwickler oder in die eigene Liste), der Briefkasten für andere
	Instanzen, die Meldungen selbst und das Lese-Token. Gilt für alle Nutzer
	der Instanz.
-->
<template>
	<div class="merlin-admin merlin-report">
		<h2>{{ t('merlin', 'Reporting') }}</h2>
		<p class="merlin-report__muted merlin-report__intro">
			{{ t('merlin', 'Incorrectly displayed articles. Reports are anonymous.') }}
		</p>

		<div v-if="error" class="merlin-admin__error">
			<span>{{ error }}</span>
		</div>

		<div class="merlin-report__targets" role="radiogroup" :aria-label="t('merlin', 'Reporting')">
			<label
				v-for="option in targets"
				:key="option.id"
				class="merlin-report__target"
				:class="{ 'is-active': target === option.id }">
				<input v-model="target" type="radio" :value="option.id" :disabled="saving">
				<span>
					<strong>{{ option.label }}</strong>
					<small>{{ option.hint }}</small>
				</span>
			</label>
		</div>
		<div v-if="target === 'merlin' && saved.inboxAllowed" class="merlin-report__inbox">
			<NcCheckboxRadioSwitch v-model="inbox" type="switch" :disabled="saving">
				{{ t('merlin', 'Accept reports from other Merlin instances') }}
			</NcCheckboxRadioSwitch>
			<small>{{ t('merlin', 'Only available on merlin.dexxes.de. Changes are saved immediately.') }}</small>
		</div>

		<template v-if="saved.target === 'merlin' || counts.open + counts.done > 0">
			<div class="merlin-report__tabs" role="tablist">
				<button
					v-for="option in filters"
					:key="option.id"
					type="button"
					role="tab"
					class="merlin-report__tab"
					:class="{ 'is-active': filter === option.id }"
					:aria-selected="filter === option.id ? 'true' : 'false'"
					@click="setFilter(option.id)">
					{{ option.label }} <small>{{ option.count }}</small>
				</button>
			</div>
			<label class="merlin-report__search">
				<Magnify :size="20" />
				<input
					v-model="search"
					type="search"
					:placeholder="t('merlin', 'Search reports')"
					:aria-label="t('merlin', 'Search reports')">
			</label>

			<p v-if="visible.length === 0" class="merlin-report__muted merlin-report__empty">
				{{ t('merlin', 'No reports.') }}
			</p>
			<ul v-else class="merlin-report__list">
				<li v-for="report in visible" :key="report.id">
					<span class="merlin-report__dot" :style="{ background: color(report.instance) }" aria-hidden="true" />
					<div class="merlin-report__text">
						<form v-if="editing && editing.id === report.id" @submit.prevent="saveEdit">
							<textarea v-model="editing.comment" rows="3" :aria-label="t('merlin', 'Comment')" />
							<input v-model.trim="editing.url" type="url" required>
							<button type="submit" class="primary">
								{{ t('merlin', 'Save') }}
							</button>
							<button type="button" @click="editing = null">
								{{ t('merlin', 'Cancel') }}
							</button>
						</form>
						<template v-else>
							<div>
								<strong>{{ site(report.url) }}</strong>
								<span class="merlin-report__muted">
									#{{ report.id }} · {{ date(report.createdAt) }}<template v-if="report.instance"> · <span :title="report.instance">{{ report.instance.slice(0, 8) }}</span></template><template v-if="report.unsent"> · {{ t('merlin', 'Not sent yet') }}</template>
								</span>
							</div>
							<div v-if="report.comment" class="merlin-report__comment">
								{{ report.comment }}
							</div>
							<a :href="report.url" target="_blank" rel="noopener noreferrer" :title="report.url">{{ report.url.replace(/^https?:\/\/(www\.)?/, '') }}</a>
						</template>
					</div>
					<div class="merlin-report__actions">
						<NcButton
							variant="tertiary"
							:aria-label="report.done ? t('merlin', 'Reopen') : t('merlin', 'Done')"
							:title="report.done ? t('merlin', 'Reopen') : t('merlin', 'Done')"
							@click="toggleDone(report)">
							<template #icon>
								<Undo v-if="report.done" :size="20" />
								<Check v-else :size="20" />
							</template>
						</NcButton>
						<NcButton
							variant="tertiary"
							:aria-label="t('merlin', 'Delete')"
							:title="t('merlin', 'Delete')"
							@click="remove(report)">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
						</NcButton>
						<NcActions>
							<NcActionButton close-after-click @click="editing = { ...report }">
								<template #icon>
									<PencilOutline :size="20" />
								</template>
								{{ t('merlin', 'Edit') }}
							</NcActionButton>
							<NcActionButton
								v-if="report.unsent && saved.target === 'developers'"
								close-after-click
								@click="send(report)">
								<template #icon>
									<SendOutline :size="20" />
								</template>
								{{ t('merlin', 'Send now') }}
							</NcActionButton>
							<template v-if="report.instance">
								<NcActionSeparator />
								<NcActionCaption :name="t('merlin', 'Instance {id}', { id: report.instance.slice(0, 8) })" />
								<NcActionButton close-after-click @click="removeInstance(report.instance)">
									<template #icon>
										<TrashCanOutline :size="20" />
									</template>
									{{ t('merlin', 'Delete all from this instance') }}
								</NcActionButton>
								<NcActionButton
									v-if="!saved.blocked.includes(report.instance)"
									close-after-click
									@click="block(report.instance, true)">
									<template #icon>
										<Cancel :size="20" />
									</template>
									{{ t('merlin', 'Block instance') }}
								</NcActionButton>
							</template>
						</NcActions>
					</div>
				</li>
			</ul>
		</template>

		<ul v-if="saved.blocked.length" class="merlin-report__blocked">
			<li class="merlin-report__caption">
				{{ t('merlin', 'Blocked instances') }}
			</li>
			<li v-for="instance in saved.blocked" :key="instance" class="merlin-report__row">
				<Cancel :size="20" />
				<code>{{ instance }}</code>
				<button type="button" class="merlin-report__link" @click="block(instance, false)">
					{{ t('merlin', 'Unblock') }}
				</button>
			</li>
		</ul>

		<div class="merlin-report__row merlin-report__token-row">
			<KeyVariant :size="20" />
			<span>{{ t('merlin', 'Read token for scripts') }}</span>
			<button type="button" class="merlin-report__link" @click="createToken">
				{{ saved.hasReadToken ? t('merlin', 'Replace token') : t('merlin', 'Create token') }}
			</button>
			<button v-if="saved.hasReadToken" type="button" class="merlin-report__link merlin-report__link--next" @click="deleteToken">
				{{ t('merlin', 'Revoke') }}
			</button>
		</div>
		<p class="merlin-report__muted merlin-report__hint">
			{{ t('merlin', 'Lets a script or assistant read the reports listed in Merlin, and nothing else.') }}
			<code>GET /api/reports</code>, <code>Authorization: Bearer …</code>
		</p>
		<p v-if="newToken" class="merlin-report__token">
			<code>{{ newToken }}</code>
			<span>{{ t('merlin', 'Copy it now. It is shown only this once.') }}</span>
		</p>
	</div>
</template>

<script>
import {
	NcActionButton, NcActionCaption, NcActions, NcActionSeparator, NcButton, NcCheckboxRadioSwitch,
} from '@nextcloud/vue'
import Cancel from 'vue-material-design-icons/Cancel.vue'
import Check from 'vue-material-design-icons/Check.vue'
import KeyVariant from 'vue-material-design-icons/KeyVariant.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import PencilOutline from 'vue-material-design-icons/PencilOutline.vue'
import SendOutline from 'vue-material-design-icons/SendOutline.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import Undo from 'vue-material-design-icons/Undo.vue'
import { loadState } from '../../platform/index.js'
import {
	createReadToken, deleteReadToken, deleteReport, fetchReports,
	deleteInstanceReports, saveReportSettings, sendReportToDevelopers, setInstanceBlocked, updateReport,
} from '../../reports.js'

export default {
	name: 'ReportAdmin',

	components: {
		Cancel,
		Check,
		KeyVariant,
		Magnify,
		NcActionButton,
		NcActionCaption,
		NcActions,
		NcActionSeparator,
		NcButton,
		NcCheckboxRadioSwitch,
		PencilOutline,
		SendOutline,
		TrashCanOutline,
		Undo,
	},

	data() {
		const saved = loadState('reportAdmin', { target: 'developers', inbox: false, inboxAllowed: false, blocked: [], hasReadToken: false })
		return {
			saved,
			target: saved.target,
			inbox: saved.inbox,
			saving: false,
			error: '',
			reports: [],
			counts: { open: 0, done: 0 },
			filter: 'open',
			search: '',
			editing: null,
			newToken: '',
		}
	},

	computed: {
		targets() {
			return [
				{
					id: 'developers',
					label: this.t('merlin', 'Send to the developers'),
					hint: this.t('merlin', 'Goes to merlin.dexxes.de: URL, comment and a random ID of this server'),
				},
				{
					id: 'merlin',
					label: this.t('merlin', 'Handle them myself'),
					hint: this.t('merlin', 'Reports stay on this server'),
				},
			]
		},

		filters() {
			return [
				{ id: 'open', label: this.t('merlin', 'Unresolved'), count: this.counts.open },
				{ id: 'done', label: this.t('merlin', 'Done'), count: this.counts.done },
				{ id: 'all', label: this.t('merlin', 'All'), count: this.counts.open + this.counts.done },
			]
		},

		visible() {
			const query = this.search.trim().toLowerCase()
			if (!query) return this.reports
			const id = /^#?(\d+)$/.exec(query)?.[1]
			return this.reports.filter(report => id
				? String(report.id).startsWith(id)
				: `${report.url} ${report.comment}`.toLowerCase().includes(query))
		},
	},

	// Ziel und Briefkasten gelten sofort, ohne Speichern-Knopf.
	watch: {
		target: 'save',
		inbox: 'save',
	},

	mounted() {
		this.load()
	},

	methods: {
		// Heute und gestern als Wort, sonst das Datum.
		date(seconds) {
			const date = new Date(seconds * 1000)
			const days = Math.round((new Date(date).setHours(0, 0, 0, 0) - new Date().setHours(0, 0, 0, 0)) / 86400000)
			return days === 0 || days === -1
				? new Intl.RelativeTimeFormat(document.documentElement.lang.replace('_', '-') || undefined, { numeric: 'auto' }).format(days, 'day')
				: date.toLocaleDateString()
		},

		site(url) {
			try {
				return new URL(url).hostname.replace(/^www\./, '')
			} catch {
				return url
			}
		},

		// Eine Farbe je Instanz, damit Meldungen derselben Instanz auffallen.
		color(instance) {
			if (!instance) return 'var(--color-primary-element)'
			const hue = parseInt(instance.slice(0, 6), 16) % 360
			return `hsl(${hue}, 65%, 45%)`
		},

		// Fehlermeldung zum Schlüssel "reason" des Servers.
		message(e) {
			const messages = {
				limit: this.t('merlin', 'The limit of 10 reports per hour is reached. The report waits and is sent later.'),
				unreachable: this.t('merlin', 'The developers\' server is not reachable right now.'),
				url: this.t('merlin', 'The URL must start with http:// or https://.'),
			}
			return messages[e?.response?.data?.reason] || this.t('merlin', 'That did not work. Please try again.')
		},

		async run(action) {
			this.error = ''
			try {
				await action()
			} catch (e) {
				this.error = this.message(e)
			}
		},

		load() {
			return this.run(async () => {
				const filter = this.filter
				const data = await fetchReports(filter)
				if (filter !== this.filter) return
				this.reports = data.reports
				this.counts = { open: data.open, done: data.done }
			})
		},

		setFilter(filter) {
			this.filter = filter
			this.editing = null
			this.load()
		},

		async save() {
			const unchanged = this.target === this.saved.target && this.inbox === this.saved.inbox
			if (this.saving || unchanged) return
			this.saving = true
			await this.run(async () => {
				this.saved = await saveReportSettings({ target: this.target, inbox: this.inbox })
				await this.load()
			})
			// Auch nach einem Fehler zeigt die Seite, was wirklich gilt.
			this.target = this.saved.target
			this.inbox = this.saved.inbox
			this.saving = false
		},

		async toggleDone(report) {
			await this.run(() => updateReport(report.id, { done: !report.done }))
			await this.load()
		},

		saveEdit() {
			return this.run(async () => {
				const { id, url, comment } = this.editing
				await updateReport(id, { url, comment })
				this.editing = null
				await this.load()
			})
		},

		async remove(report) {
			if (!confirm(this.t('merlin', 'Delete report #{id}?', { id: report.id }))) return
			await this.run(() => deleteReport(report.id))
			await this.load()
		},

		async send(report) {
			await this.run(async () => {
				await sendReportToDevelopers(report.id)
				await this.load()
			})
		},

		async removeInstance(instance) {
			if (!confirm(this.t('merlin', 'Delete all reports from instance {id}?', { id: instance.slice(0, 8) }))) return
			await this.run(() => deleteInstanceReports(instance))
			await this.load()
		},

		block(instance, blocked) {
			return this.run(async () => {
				this.saved = await setInstanceBlocked(instance, blocked)
			})
		},

		createToken() {
			return this.run(async () => {
				this.newToken = await createReadToken()
				this.saved = { ...this.saved, hasReadToken: true }
			})
		},

		deleteToken() {
			return this.run(async () => {
				this.saved = await deleteReadToken()
				this.newToken = ''
			})
		},
	},
}
</script>

<style scoped>
/* Wie die Sidebar: flach, dünne Linien, Akzentfarbe nur für das Aktive. */
.merlin-report {
	--merlin-report-line: color-mix(in srgb, var(--color-main-text) 15%, transparent);
	--merlin-report-hover: color-mix(in srgb, var(--color-primary-element) 10%, transparent);
	max-width: 900px;
}

.merlin-report ul {
	list-style: none;
	margin: 0;
	padding: 0;
}

.merlin-report__muted,
.merlin-report small {
	color: var(--color-text-maxcontrast);
}

.merlin-report__intro {
	margin-bottom: 16px;
}

.merlin-admin__error {
	padding: 10px 12px;
	border-radius: var(--border-radius-large, 8px);
	margin-bottom: 12px;
	color: #fff;
	background-color: var(--color-error, #e9322d);
}

.merlin-report__targets {
	display: grid;
	grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
	gap: 12px;
}

.merlin-report__target {
	display: flex;
	gap: 12px;
	padding: 14px 16px;
	border: 2px solid var(--merlin-report-line);
	border-radius: var(--border-radius-large, 8px);
	cursor: pointer;
}

.merlin-report__target.is-active {
	border-color: var(--color-primary-element);
	background: color-mix(in srgb, var(--color-primary-element) 6%, transparent);
}

.merlin-report__target input {
	flex: none;
	width: 18px;
	height: 18px;
	min-height: 0;
	margin: 3px 0 0;
	accent-color: var(--color-primary-element);
	cursor: pointer;
}

.merlin-report__target strong,
.merlin-report__target small {
	display: block;
	cursor: pointer;
}

.merlin-report__inbox {
	margin-top: 12px;
	padding: 8px 16px;
	border-radius: var(--border-radius-large, 8px);
	background: color-mix(in srgb, var(--color-main-text) 4%, transparent);
}

.merlin-report__inbox small {
	display: block;
	/* Bündig mit dem Text neben dem Schalter. */
	padding-inline-start: 46px;
}

.merlin-report__tabs {
	display: flex;
	margin-top: 24px;
	border-bottom: 1px solid var(--merlin-report-line);
}

/* Die Kern-Stile von Nextcloud geben jedem Button Kasten und Abstand. */
.merlin-report .merlin-report__tab {
	flex: 1;
	margin: 0;
	padding: 6px 8px;
	border: 0;
	border-bottom: 2px solid transparent;
	border-radius: 0;
	background: transparent;
	font: inherit;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	cursor: pointer;
}

.merlin-report .merlin-report__tab:hover {
	background: var(--merlin-report-hover);
}

.merlin-report .merlin-report__tab.is-active {
	border-bottom-color: var(--color-primary-element);
	color: var(--color-primary-element);
}

.merlin-report__tab small {
	font-weight: 400;
}

.merlin-report__search {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 8px 0;
	padding: 0 10px;
	border: 1px solid var(--color-border-maxcontrast, #6b6b6b);
	border-radius: var(--border-radius-large, 8px);
}

.merlin-report .merlin-report__search input {
	flex: 1;
	margin: 0;
	border: 0;
	background: transparent;
	box-shadow: none;
}

.merlin-report__search:focus-within {
	outline: 2px solid var(--color-primary-element);
}

.merlin-report__empty {
	padding: 12px 8px;
}

.merlin-report__list li {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	padding: 10px 8px;
	border-bottom: 1px solid var(--merlin-report-line);
}

.merlin-report__list li:hover,
.merlin-report__list li:focus-within {
	background: var(--merlin-report-hover);
}

.merlin-report__dot {
	flex: none;
	width: 14px;
	height: 14px;
	margin: 4px 3px 0;
	border-radius: 50%;
}

.merlin-report__text {
	flex: 1;
	min-width: 0;
}

.merlin-report__comment {
	white-space: pre-line;
	overflow-wrap: anywhere;
}

.merlin-report__text a {
	display: block;
	overflow: hidden;
	font-size: 13px;
	text-overflow: ellipsis;
	white-space: nowrap;
	color: var(--color-text-maxcontrast);
}

.merlin-report__text a:hover,
.merlin-report__text a:focus-visible {
	color: var(--color-primary-element);
	text-decoration: underline;
}

.merlin-report__text input,
.merlin-report__text textarea {
	width: 100%;
	box-sizing: border-box;
}

.merlin-report__actions {
	display: flex;
	flex: none;
}

/* Wie bei den Tags: die Aktionen erst beim Überfahren, per Tastatur oder bei
   offenem Menü. Ohne Zeiger (Touch) bleiben sie sichtbar. */
@media (hover: hover) {
	.merlin-report__list li:not(:hover):not(:focus-within):not(:has([aria-expanded="true"])) .merlin-report__actions {
		opacity: 0;
	}
}

.merlin-report__caption {
	padding: 16px 8px 4px;
	font-weight: 700;
	color: var(--color-primary-element);
}

.merlin-report__row {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px;
	min-height: var(--default-clickable-area, 34px);
	padding: 0 8px;
}

.merlin-report__token-row {
	margin-top: 8px;
}

.merlin-report .merlin-report__link {
	margin: 0 0 0 auto;
	border: 0;
	background: transparent;
	font: inherit;
	font-weight: 600;
	color: var(--color-primary-element);
	cursor: pointer;
}

.merlin-report .merlin-report__link--next {
	margin-left: 0;
}

.merlin-report .merlin-report__link:hover {
	background: var(--merlin-report-hover);
}

.merlin-report__hint {
	padding: 0 8px;
	font-size: 13px;
}

.merlin-report__token code {
	display: block;
	word-break: break-all;
	user-select: all;
}
</style>
