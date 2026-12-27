// Zugriff auf das merlin-reports-Meldungsbackend über Merlins eigenen
// Server (ReportController). Ein direkter fetch() aus dem Browser auf eine
// andere Origin scheitert an CORS, sobald das Backend keinen
// Access-Control-Allow-Origin-Header schickt (z. B. bei einem per HTTP Basic
// Auth geschützten Verzeichnis, das mit 401 antwortet).
import { appUrl, http } from './platform/index.js'

/**
 * Backend der Instanz speichern (nur Admins). Ein leeres Passwort behält das
 * gespeicherte.
 *
 * @return {Promise<{url: string, user: string, hasPassword: boolean}>}
 */
export async function saveReportBackend({ url, user, password }) {
	const { data } = await http.put(appUrl('/api/admin/report-backend'), { url, user, password })
	return data
}

/**
 * Prüft das gespeicherte Backend.
 *
 * @return {Promise<'ok'|'auth'|'unexpected'|'error'>}
 */
export async function pingReportBackend() {
	try {
		const { data } = await http.get(appUrl('/api/report-backend/ping'), {
			timeout: 15000,
		})
		return ['ok', 'auth', 'unexpected'].includes(data?.status) ? data.status : 'error'
	} catch {
		return 'error'
	}
}

/**
 * Meldet einen Artikel an das in der Verwaltung eingetragene Backend.
 * Wirft bei jedem Fehler; err.reportStatus ist 'auth', wenn das Backend die
 * Anmeldung verweigert hat.
 *
 * @param {string} articleUrl URL des Artikels
 * @param {string} comment Kommentar der Meldung
 */
export async function sendArticleReport(articleUrl, comment) {
	try {
		await http.post(appUrl('/api/report-backend/report'), {
			url: articleUrl,
			comment,
		})
	} catch (err) {
		err.reportStatus = err?.response?.data?.status || 'error'
		throw err
	}
}
