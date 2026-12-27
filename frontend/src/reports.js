// Meldungen fehlerhaft dargestellter Artikel: melden und, für Admins, die
// Verwaltung (core/src/Api/ReportApi.php).
import { appUrl, http } from './platform/index.js'

/**
 * Meldet einen Artikel. Die Meldung ist anonym.
 *
 * @param {string} articleUrl URL des Artikels
 * @param {string} comment Kommentar der Meldung
 */
export async function sendArticleReport(articleUrl, comment) {
	await http.post(appUrl('/api/report-backend/report'), { url: articleUrl, comment })
}

/** @param {'open'|'done'|'all'} filter */
export async function fetchReports(filter) {
	const { data } = await http.get(appUrl('/api/admin/reports'), { params: { filter } })
	return data
}

export async function updateReport(id, changes) {
	const { data } = await http.put(appUrl(`/api/admin/reports/${id}`), changes)
	return data
}

export async function deleteReport(id) {
	await http.delete(appUrl(`/api/admin/reports/${id}`))
}

/** Liegengebliebene Meldung an die Entwickler senden. */
export async function sendReportToDevelopers(id) {
	await http.post(appUrl(`/api/admin/reports/${id}/send`))
}

export async function saveReportSettings(settings) {
	const { data } = await http.put(appUrl('/api/admin/report-settings'), settings)
	return data
}

export async function setInstanceBlocked(instance, blocked) {
	const { data } = await http.put(appUrl(`/api/admin/report-instances/${instance}`), { blocked })
	return data
}

export async function deleteInstanceReports(instance) {
	await http.delete(appUrl(`/api/admin/report-instances/${instance}/reports`))
}

export async function createReadToken() {
	const { data } = await http.post(appUrl('/api/admin/report-token'))
	return data.token
}

export async function deleteReadToken() {
	const { data } = await http.delete(appUrl('/api/admin/report-token'))
	return data
}
