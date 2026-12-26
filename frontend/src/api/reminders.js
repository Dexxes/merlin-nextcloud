import { appUrl, http } from '../platform/index.js'

// Erinnerungen an Artikel, von allen Geräten geteilt. Zeitpunkte sind
// Unix-Sekunden. Die Weboberfläche benachrichtigt nicht selbst.

export async function listReminders() {
	const { data } = await http.get(appUrl('/api/reminders'))
	return data.reminders
}

export async function setReminder(articleId, remindAt) {
	const { data } = await http.put(appUrl(`/api/articles/${articleId}/reminder`), { remindAt })
	return data
}

/** Mit `remindAt` nur, wenn der Termin noch dieser ist („Ignorieren“). */
export async function deleteReminder(articleId, remindAt) {
	const query = remindAt ? `?remindAt=${remindAt}` : ''
	await http.delete(appUrl(`/api/articles/${articleId}/reminder${query}`))
}
