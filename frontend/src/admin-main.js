import { createApp } from 'vue'
import { translate, translatePlural } from './platform/index.js'
import ContentFilterAdmin from './components/admin/ContentFilterAdmin.vue'
import RetentionAdmin from './components/admin/RetentionAdmin.vue'
import ReportAdmin from './components/admin/ReportAdmin.vue'

// Kein Vuex-Store: die Admin-Oberfläche hält ihren Zustand lokal in der
// Wurzelkomponente und teilt ihn mit niemandem (siehe vite.config.mjs).

// Die Merlin-Admin-Sektion besteht aus drei ISettings (RetentionAdminSettings,
// ReportAdminSettings, AdminSettings), die sich dieses Skript teilen: jede App nur montieren, wenn
// ihr Container auf der Seite steht.
const mounts = [
	['#merlin-admin-retention', RetentionAdmin],
	['#merlin-admin-report', ReportAdmin],
	['#merlin-admin-settings', ContentFilterAdmin],
]

for (const [selector, component] of mounts) {
	if (!document.querySelector(selector)) {
		continue
	}
	const app = createApp(component)
	app.config.globalProperties.t = translate
	app.config.globalProperties.n = translatePlural
	app.mount(selector)
}
