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

			<div class="tabs" role="tablist">
				<button v-for="item in tabs"
					:key="item.id"
					type="button"
					role="tab"
					:aria-selected="tab === item.id"
					:class="['tab', { 'tab--active': tab === item.id }]"
					@click="tab = item.id">
					<component :is="item.icon" :size="18" />
					{{ item.label }}
				</button>
			</div>

			<!-- v-show: ungespeicherte Eingaben bleiben beim Wechsel erhalten -->
			<AdminUsers v-if="!embedded" v-show="tab === 'users'" />
			<div v-show="tab === 'retention'" class="card">
				<RetentionAdmin />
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
import AdminUsers from './AdminUsers.vue'
import ContentFilterAdmin from './ContentFilterAdmin.vue'
import RetentionAdmin from './RetentionAdmin.vue'
import ReportAdmin from './ReportAdmin.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'

export default {
	name: 'Administration',

	components: { AdminUsers, ContentFilterAdmin, RetentionAdmin, ReportAdmin },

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
				{ id: 'retention', label: this.t('merlin', 'Retention'), icon: markRaw(ArchiveClockOutline) },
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

.tabs { display: flex; gap: 4px; overflow-x: auto; margin-bottom: 20px; border-bottom: 1px solid var(--color-border); }
.tab {
	display: flex;
	align-items: center;
	gap: 8px;
	margin: 0;
	padding: 10px 16px;
	white-space: nowrap;
	font-weight: 500;
	color: var(--color-text-lighter);
	background: transparent;
	border: 0;
	border-bottom: 2px solid transparent;
	border-radius: 0;
}
/* Nextclouds Knopfstile hinterlegen Hover und Fokus sonst grau mit dunklem Rand. */
.tab:hover, .tab:focus, .tab:active { background: var(--color-background-hover) !important; }
.tab:not(.tab--active):hover, .tab:not(.tab--active):focus, .tab:not(.tab--active):active { border-bottom-color: transparent !important; }
.tab--active:hover, .tab--active:focus, .tab--active:active { border-bottom-color: var(--color-primary-element) !important; }
.tab--active { color: var(--color-primary-element); border-bottom-color: var(--color-primary-element); }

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
	.tab { padding: 10px 6px; gap: 6px; font-size: 14px; }
	.card { padding: 16px; }
}
</style>
