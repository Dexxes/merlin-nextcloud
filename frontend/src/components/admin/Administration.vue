<!--
	Verwaltung: Benutzer, Löschfrist, Meldungen und Content-Filter in Tabs.
	Standalone als Ansicht der App; in Nextcloud (embedded) als Seite der
	Verwaltungseinstellungen, ohne „Benutzer“.
-->
<template>
	<div :class="['administration-scroll', { 'administration-scroll--embedded': embedded }]">
		<div class="administration">
			<h2 class="administration__title">{{ t('merlin', 'Administration') }}</h2>
			<p v-if="!embedded" class="administration__subtitle">{{ t('merlin', 'Users and rules for this server.') }}</p>

			<TabBar v-model="tab" :tabs="tabs" />

			<!-- v-show: ungespeicherte Eingaben bleiben beim Wechsel erhalten -->
			<AdminUsers v-if="!embedded" v-show="tab === 'users'" />
			<div v-show="tab === 'retention'" class="card">
				<RetentionAdmin />
			</div>
			<div v-show="tab === 'sharing'" class="card">
				<SiteSharingAdmin />
			</div>
			<div v-show="tab === 'reports'" class="card">
				<ReportAdmin />
			</div>
			<div v-show="tab === 'filters'" class="card">
				<ContentFilterAdmin />
			</div>
		</div>
	</div>
</template>

<script>
import { markRaw } from 'vue'
import AccountGroupOutline from 'vue-material-design-icons/AccountGroupOutline.vue'
import ArchiveClockOutline from 'vue-material-design-icons/ArchiveClockOutline.vue'
import FilterCogOutline from 'vue-material-design-icons/FilterCogOutline.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import TabBar from '../TabBar.vue'
import AdminUsers from './AdminUsers.vue'
import ContentFilterAdmin from './ContentFilterAdmin.vue'
import RetentionAdmin from './RetentionAdmin.vue'
import ReportAdmin from './ReportAdmin.vue'
import SiteSharingAdmin from './SiteSharingAdmin.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'

export default {
	name: 'Administration',

	components: { TabBar, AdminUsers, ContentFilterAdmin, RetentionAdmin, ReportAdmin, SiteSharingAdmin },

	props: {
		embedded: { type: Boolean, default: false },
	},

	data() {
		return { tab: this.embedded ? 'retention' : 'users' }
	},

	computed: {
		tabs() {
			const tabs = [
				{ id: 'users', label: this.t('merlin', 'Users'), icon: markRaw(AccountGroupOutline) },
				{ id: 'retention', label: this.t('merlin', 'Retention period'), icon: markRaw(ArchiveClockOutline) },
				{ id: 'sharing', label: this.t('merlin', 'Paywall'), icon: markRaw(LockOutline) },
				{ id: 'reports', label: this.t('merlin', 'Reporting'), icon: markRaw(AlertCircleOutline) },
				{ id: 'filters', label: this.t('merlin', 'Content filters'), icon: markRaw(FilterCogOutline) },
			]
			return this.embedded ? tabs.filter(tab => tab.id !== 'users') : tabs
		},
	},
}
</script>

<style scoped>
.administration-scroll {
	height: 100%;
	overflow-y: auto;
	padding: 32px 40px 48px;
	box-sizing: border-box;
}
.administration { max-width: 900px; margin: 0 auto; }
/* In Nextcloud scrollt die Einstellungsseite selbst; links ausgerichtet wie dort. */
.administration-scroll--embedded { height: auto; overflow: visible; padding: 24px 28px; }
.administration-scroll--embedded .administration { margin: 0; max-width: 1100px; }
.administration__title { font-size: 28px; font-weight: 700; margin: 0 0 8px; letter-spacing: -0.2px; }
.administration__subtitle { color: var(--color-text-lighter); font-size: 14px; margin: 0 0 20px; }

/* Die Überschrift steht schon im Reiter. */
.card :deep(.merlin-admin > h2) { display: none; }
.card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 24px;
}

@media (max-width: 720px) {
	.administration-scroll { padding: 56px 14px 32px; }
	.administration__title { font-size: 22px; }
	.card { padding: 16px; }
}
</style>
