<!--
	Verwaltung: wohin „Fehlerhaft dargestellten Artikel melden“ geht (an die
	Merlin-Entwickler oder in die eigene Liste), der Briefkasten für andere
	Instanzen, die Meldungen selbst und das Lese-Token. Gilt für alle Nutzer
	der Instanz.
-->
<template>
	<div class="merlin-admin merlin-report">
		<h2>{{ t('merlin', 'Reporting') }}</h2>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'Reports are anonymous: besides the address and the comment, only a random ID of the sending instance is kept. Applies to all users.') }}
		</p>

		<div v-if="error" class="merlin-admin__error">
			<span>{{ error }}</span>
		</div>

		<fieldset class="merlin-report__target">
			<label>
				<input v-model="target" type="radio" value="developers">
				<span>{{ t('merlin', 'Send reports to the Merlin developers') }}</span>
			</label>
			<p v-if="target === 'developers'" class="merlin-admin__intro">
				{{ t('merlin', 'Sent to merlin.dexxes.de: the address of the article, the comment and a random ID of this server. Users are told this before they report.') }}
			</p>
			<label>
				<input v-model="target" type="radio" value="merlin">
				<span>{{ t('merlin', 'Handle reports myself') }}</span>
			</label>
			<label v-if="target === 'merlin' && saved.inboxAllowed" class="merlin-report__inbox">
				<input v-model="inbox" type="checkbox">
				<span>{{ t('merlin', 'Accept reports from other Merlin instances') }}</span>
			</label>
		</fieldset>

		<button class="primary" :disabled="saving || !changed" @click="save">
			{{ t('merlin', 'Save') }}
		</button>

		<template v-if="saved.target === 'merlin' || counts.open + counts.done > 0">
			<div class="merlin-report__toolbar">
				<div class="merlin-report__filters">
					<button
						v-for="option in filters"
						:key="option.id"
						type="button"
						:class="{ 'merlin-report__filter--active': filter === option.id }"
						:aria-pressed="filter === option.id"
						@click="setFilter(option.id)">
						{{ option.label }} {{ option.count }}
					</button>
				</div>
				<input
					v-model="search"
					type="search"
					class="merlin-report__search"
					:placeholder="t('merlin', 'Search by number, site or text')"
					:aria-label="t('merlin', 'Search reports')">
			</div>

			<p v-if="visible.length === 0" class="merlin-admin__intro">
				{{ t('merlin', 'No reports.') }}
			</p>
			<ul v-else class="merlin-report__list">
				<li v-for="report in visible" :key="report.id">
					<input
						type="checkbox"
						class="merlin-report__done"
						:checked="report.done"
						:aria-label="t('merlin', 'Done')"
						:title="t('merlin', 'Done')"
						@change="toggleDone(report)">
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
							<strong>#{{ report.id }}</strong>
							<span class="merlin-report__comment">{{ report.comment }}</span>
							<a :href="report.url" target="_blank" rel="noopener noreferrer">{{ report.url }}</a>
							<small>{{ date(report.createdAt) }}<template v-if="report.instance"> · {{ t('merlin', 'Instance {id}', { id: report.instance.slice(0, 8) }) }}</template><template v-if="report.unsent"> · {{ t('merlin', 'Not sent yet') }}</template></small>
						</template>
					</div>
					<div class="merlin-report__actions">
						<button v-if="report.unsent && saved.target === 'developers'" type="button" @click="send(report)">
							{{ t('merlin', 'Send now') }}
						</button>
						<button type="button" @click="editing = { ...report }">
							{{ t('merlin', 'Edit') }}
						</button>
						<button type="button" @click="remove(report)">
							{{ t('merlin', 'Delete') }}
						</button>
						<template v-if="report.instance">
							<button type="button" @click="removeInstance(report.instance)">
								{{ t('merlin', 'Delete all from this instance') }}
							</button>
							<button
								v-if="!saved.blocked.includes(report.instance)"
								type="button"
								@click="block(report.instance, true)">
								{{ t('merlin', 'Block instance') }}
							</button>
						</template>
					</div>
				</li>
			</ul>
		</template>

		<template v-if="saved.blocked.length">
			<h3>{{ t('merlin', 'Blocked instances') }}</h3>
			<ul class="merlin-report__blocked">
				<li v-for="instance in saved.blocked" :key="instance">
					<code>{{ instance }}</code>
					<button type="button" @click="block(instance, false)">
						{{ t('merlin', 'Unblock') }}
					</button>
				</li>
			</ul>
		</template>

		<h3>{{ t('merlin', 'Read token') }}</h3>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'Lets a script or assistant read the reports listed in Merlin, and nothing else.') }}
			<code>GET /api/reports</code>, <code>Authorization: Bearer …</code>
		</p>
		<p v-if="newToken" class="merlin-report__token">
			<code>{{ newToken }}</code>
			<span>{{ t('merlin', 'Copy it now. It is shown only this once.') }}</span>
		</p>
		<button type="button" @click="createToken">
			{{ saved.hasReadToken ? t('merlin', 'Replace token') : t('merlin', 'Create token') }}
		</button>
		<button v-if="saved.hasReadToken" type="button" @click="deleteToken">
			{{ t('merlin', 'Revoke') }}
		</button>
	</div>
</template>

<script>
import { loadState } from '../../platform/index.js'
import {
	createReadToken, deleteReadToken, deleteReport, fetchReports,
	deleteInstanceReports, saveReportSettings, sendReportToDevelopers, setInstanceBlocked, updateReport,
} from '../../reports.js'

export default {
	name: 'ReportAdmin',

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
		changed() {
			if (this.target !== this.saved.target) return true
			return this.target === 'merlin' && this.inbox !== this.saved.inbox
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

	mounted() {
		this.load()
	},

	methods: {
		date(seconds) {
			return new Date(seconds * 1000).toLocaleDateString()
		},

		// Fehlermeldung zum Schlüssel "reason" des Servers.
		message(e) {
			const messages = {
				limit: this.t('merlin', 'The limit of 10 reports per hour is reached. The report waits and is sent later.'),
				unreachable: this.t('merlin', 'The developers\' server is not reachable right now.'),
				url: this.t('merlin', 'The address must start with http:// or https://.'),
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
			if (this.saving || !this.changed) return
			this.saving = true
			await this.run(async () => {
				this.saved = await saveReportSettings({ target: this.target, inbox: this.inbox })
				this.inbox = this.saved.inbox
			})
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
.merlin-admin {
	max-width: 1100px;
}

.merlin-admin__intro {
	max-width: 70ch;
	color: var(--color-text-maxcontrast);
	margin-bottom: 16px;
}

.merlin-admin__error {
	padding: 10px 12px;
	border-radius: var(--border-radius-large, 8px);
	margin-bottom: 12px;
	color: #fff;
	background-color: var(--color-error, #e9322d);
}

.merlin-report__target {
	border: 0;
	margin: 0 0 12px;
	padding: 0;
}

.merlin-report__target label {
	display: flex;
	align-items: center;
	gap: 8px;
	margin-bottom: 6px;
}

.merlin-report__target input,
.merlin-report__done {
	flex: none;
	width: 18px;
	height: 18px;
	min-height: 0;
	margin: 0;
}

.merlin-report__target .merlin-report__inbox {
	margin-left: 26px;
}

/* Nextcloud gibt Eingabefeldern sonst nur die Standardbreite. */
.merlin-report__text input,
.merlin-report__text textarea {
	width: 100%;
	box-sizing: border-box;
}

.merlin-report__toolbar {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	gap: 8px;
	margin: 24px 0 8px;
}

.merlin-report__filters {
	display: flex;
	gap: 4px;
}

.merlin-report__filters .merlin-report__filter--active {
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-element-text, #fff);
}

.merlin-report__search {
	flex: 1;
	max-width: 320px;
	min-width: 180px;
}

.merlin-report__list {
	list-style: none;
	margin: 0 0 24px;
	padding: 0;
}

.merlin-report__list li {
	display: flex;
	flex-wrap: wrap;
	align-items: flex-start;
	gap: 12px;
	padding: 12px 0;
	border-top: 1px solid var(--color-border, #e0e0e0);
}

.merlin-report__done {
	margin-top: 3px;
}

.merlin-report__text {
	display: flex;
	flex: 1;
	flex-direction: column;
	gap: 2px;
	min-width: 220px;
	overflow-wrap: anywhere;
}

.merlin-report__comment {
	white-space: pre-line;
}

.merlin-report__text a {
	text-decoration: underline;
}

.merlin-report__text small {
	color: var(--color-text-maxcontrast);
}

.merlin-report__blocked {
	list-style: none;
	padding: 0;
}

.merlin-report__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 4px;
}

.merlin-report__token code {
	display: block;
	word-break: break-all;
	user-select: all;
}

.merlin-report h3 {
	margin-top: 24px;
}
</style>
