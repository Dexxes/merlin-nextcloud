// Der Lesemodus (Einstellung „theme“) gilt für die ganze Oberfläche, nicht nur
// für den Leser. Dazu trägt <body>:
//   data-merlin-mode="light|dark|sepia"  nur bei ausdrücklicher Wahl; die
//                                        Farben dazu stehen in reading-theme.css
//   data-merlin-dark                     wenn die Oberfläche gerade dunkel ist,
//                                        auch bei „System“
// Bei „System“ bleiben die Farben die von Nextcloud bzw. (standalone) die des
// Betriebssystems.
import { reactive } from 'vue'
import './reading-theme.css'

/** Was gerade zu sehen ist: 'light', 'dark' oder 'sepia'. */
export const readingTheme = reactive({ mode: 'light' })

const systemDark = window.matchMedia('(prefers-color-scheme: dark)')
let setting = 'auto'

// Ob das Theme von Nextcloud (oder des Standalone-Servers) dunkel ist. <body>
// selbst bekommt keine Lesemodus-Farben, zeigt also immer dessen Werte.
function themeIsDark() {
	const invert = getComputedStyle(document.body).getPropertyValue('--background-invert-if-dark').trim()
	return invert ? invert !== 'no' : systemDark.matches
}

function sync() {
	const explicit = ['light', 'dark', 'sepia'].includes(setting) ? setting : null
	if (explicit) {
		document.body.dataset.merlinMode = explicit
	} else {
		delete document.body.dataset.merlinMode
	}
	readingTheme.mode = explicit || (themeIsDark() ? 'dark' : 'light')
	document.body.toggleAttribute('data-merlin-dark', readingTheme.mode === 'dark')
}

// Erst nach dem Theme-Shim (standalone/theme.js), das auf denselben Wechsel hört.
systemDark.addEventListener('change', () => setTimeout(sync))

export function applyReadingTheme(value) {
	setting = value || 'auto'
	sync()
}
