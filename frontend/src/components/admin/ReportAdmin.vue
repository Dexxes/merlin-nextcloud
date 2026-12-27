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

		<p v-if="status" role="status">
			<template v-if="status === 'checking'">{{ t('merlin', 'Checking…') }}</template>
			<template v-else-if="status === 'ok'">✓ {{ t('merlin', 'Reachable') }}</template>
			<template v-else-if="status === 'unexpected'">! {{ t('merlin', 'Reachable, but no ping response') }}</template>
			<template v-else-if="status === 'auth'">✗ {{ t('merlin', 'Login required') }}</template>
			<template v-else>✗ {{ t('merlin', 'Not reachable') }}</template>
		</p>
		<p v-if="status === 'auth'" class="merlin-admin__intro">
			{{ t('merlin', 'The report backend asks for a login (HTTP Basic Auth). Add the credentials to the URL, e.g. https://user:password@example.com/merlin-reports/') }}
		</p>

		<button class="primary" :disabled="saving || url === saved" @click="save">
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
		const { url } = loadState('reportAdmin', { url: '' })
		return { url, saved: url, status: '', saving: false, error: '' }
	},

	mounted() {
		this.check()
	},

	methods: {
		async check() {
			const url = this.saved
			if (!url) {
				this.status = ''
				return
			}
			this.status = 'checking'
			const status = await pingReportBackend(url)
			if (url === this.saved) this.status = status
		},

		async save() {
			if (this.saving || this.url === this.saved) return
			this.saving = true
			this.error = ''
			try {
				this.saved = this.url = await saveReportBackend(this.url)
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
</style>
