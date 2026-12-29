<template>
	<div class="merlin-admin">
		<h2>{{ t('merlin', 'Paywall') }}</h2>
		<p class="merlin-admin__intro">
			{{ t('merlin', 'Users can share their subscription login with other accounts on this server. Turning this off also pauses existing shares.') }}
		</p>

		<div v-if="error" class="merlin-admin__error">
			<span>{{ error }}</span>
		</div>

		<label class="merlin-sharing__toggle">
			<input
				type="checkbox"
				:checked="enabled"
				:disabled="busy || enabled === null"
				@change="save($event.target.checked)">
			<span>{{ t('merlin', 'Allow sharing subscriptions') }}</span>
		</label>
	</div>
</template>

<script>
import { getAdminSiteSharing, saveAdminSiteSharing } from '../../api/siteCredentials.js'

export default {
	name: 'SiteSharingAdmin',

	data() {
		return { enabled: null, busy: false, error: '' }
	},

	async mounted() {
		try {
			this.enabled = await getAdminSiteSharing()
		} catch (e) {
			this.error = this.t('merlin', 'Could not load the setting.')
		}
	},

	methods: {
		async save(value) {
			const before = this.enabled
			this.enabled = value
			this.busy = true
			this.error = ''
			try {
				this.enabled = await saveAdminSiteSharing(value)
			} catch (e) {
				this.enabled = before
				this.error = this.t('merlin', 'Could not save the change')
			} finally {
				this.busy = false
			}
		},
	},
}
</script>

<style scoped>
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

.merlin-sharing__toggle {
	display: flex;
	align-items: center;
	gap: 8px;
}
</style>
