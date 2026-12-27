import { createApp } from 'vue'
import { translate, translatePlural } from './platform/index.js'
import Administration from './components/admin/Administration.vue'

// Kein Vuex-Store: die Admin-Oberfläche hält ihren Zustand lokal in der
// Wurzelkomponente und teilt ihn mit niemandem (siehe vite.config.mjs).

// Benutzer verwaltet Nextcloud selbst, deshalb ohne diesen Tab.
const app = createApp(Administration, { embedded: true })
app.config.globalProperties.t = translate
app.config.globalProperties.n = translatePlural
app.mount('#merlin-admin-settings')
