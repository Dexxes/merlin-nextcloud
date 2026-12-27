<!--
	Verwaltung: wohin „Fehlerhaft dargestellten Artikel melden“ sendet. Gilt
	für alle Nutzer der Instanz.
-->
<template>
	<div class="merlin-admin merlin-report">
		<h2>{{ t('merlin', 'Reporting') }}</h2>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'Where reported articles are sent. Applies to all users.') }}
		</p>

		<div v-if="error" class="merlin-admin__error">
			<span>{{ error }}</span>
		</div>

		<label class="merlin-report__field">
			<span>{{ t('merlin', 'Report backend URL') }}</span>
			<input
				v-model.trim="url"
				type="url"
				:placeholder="t('merlin', 'https://…/merlin-reports/')"
				spellcheck="false"
				autocomplete="off"
				@keyup.enter="save">
		</label>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'URL of your merlin-reports installation, e.g. https://cloud.example.com/merlin-reports/') }}
		</p>

		<label class="merlin-report__field">
			<span>{{ t('merlin', 'Username') }}</span>
			<input
				v-model.trim="user"
				type="text"
				spellcheck="false"
				autocapitalize="none"
				autocomplete="off"
				@keyup.enter="save">
		</label>
		<label class="merlin-report__field">
			<span>{{ t('merlin', 'Password') }}</span>
			<input
				v-model="password"
				type="password"
				:placeholder="saved.hasPassword ? t('merlin', 'Saved, leave empty to keep it') : ''"
				autocomplete="new-password"
				@keyup.enter="save">
		</label>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'Only needed if the report backend is protected with a login (HTTP Basic Auth).') }}
		</p>

		<p v-if="status" role="status">
			<template v-if="status === 'checking'">{{ t('merlin', 'Checking…') }}</template>
			<template v-else-if="status === 'ok'">✓ {{ t('merlin', 'Reachable') }}</template>
			<template v-else-if="status === 'unexpected'">! {{ t('merlin', 'Reachable, but no ping response') }}</template>
			<template v-else-if="status === 'auth'">✗ {{ t('merlin', 'Login required') }}</template>
			<template v-else>✗ {{ t('merlin', 'Not reachable') }}</template>
		</p>
		<p v-if="status === 'auth'" class="merlin-admin__intro">
			{{ t('merlin', 'The report backend asks for a login. Check username and password.') }}
		</p>

		<button class="primary" :disabled="saving || !changed" @click="save">
			{{ t('merlin', 'Save') }}
		</button>
	</div>
</template>

<script>
import { loadState } from '../../platform/index.js'
import { pingReportBackend, saveReportBackend } from '../../report-backend.js'

export default {
	name: 'ReportAdmin',

	data() {
		const saved = loadState('reportAdmin', { url: '', user: '', hasPassword: false })
		return { url: saved.url, user: saved.user, password: '', saved, status: '', saving: false, error: '' }
	},

	computed: {
		changed() {
			return this.url !== this.saved.url || this.user !== this.saved.user || this.password !== ''
		},
	},

	mounted() {
		this.check()
	},

	methods: {
		async check() {
			const saved = this.saved
			if (!saved.url) {
				this.status = ''
				return
			}
			this.status = 'checking'
			const status = await pingReportBackend()
			if (saved === this.saved) this.status = status
		},

		async save() {
			if (this.saving || !this.changed) return
			this.saving = true
			this.error = ''
			try {
				this.saved = await saveReportBackend({ url: this.url, user: this.user, password: this.password })
				this.url = this.saved.url
				this.user = this.saved.user
				this.password = ''
				this.check()
			} catch (e) {
				this.error = this.t('merlin', 'Could not save the report backend URL.')
			} finally {
				this.saving = false
			}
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

.merlin-admin__error,
.merlin-admin__notice {
	padding: 10px 12px;
	border-radius: var(--border-radius-large, 8px);
	margin-bottom: 12px;
	color: #fff;
}

.merlin-admin__error {
	background-color: var(--color-error, #e9322d);
}

.merlin-admin__notice {
	background-color: var(--color-success, #46ba61);
}

/* Nextcloud gibt Eingabefeldern sonst nur die Standardbreite. */
.merlin-report__field input {
	width: 100%;
	box-sizing: border-box;
}

.merlin-report__field {
	display: flex;
	flex-direction: column;
	gap: 4px;
	max-width: 70ch;
	margin-bottom: 4px;
}

.merlin-report__field + .merlin-report__field {
	margin-top: 12px;
}
</style>
