// Persönliche Content-Filter im Standalone-Server (/settings): Theme-Shim,
// dann dieselbe Oberfläche wie in Nextclouds persönlichen Einstellungen.
import './theme.js'
import './settings-page.css'
import '../personal-main.js'
import { getSettings } from '../api/settings.js'
import { applyReadingTheme } from '../reading-theme.js'

// Die Seite steht für sich, den Lesemodus holt sie deshalb selbst.
getSettings()
	.then((settings) => applyReadingTheme(settings.theme))
	.catch(() => {})
