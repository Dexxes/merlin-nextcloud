import { appUrl, http } from '../platform/index.js'

// Lesestatistik, siehe core/src/Api/StatsApi.php. Zeitpunkte sind Unix-Sekunden.

export async function getStats({ from, to } = {}) {
	const params = { tzOffset: -new Date().getTimezoneOffset() }
	if (from) params.from = from
	if (to) params.to = to
	const { data } = await http.get(appUrl('/api/stats'), { params })
	return data
}

export async function sendStatsEvents(events) {
	await http.post(appUrl('/api/stats/events'), { events })
}

/** @param {'all'|'locations'} what */
export async function deleteStats(what) {
	await http.delete(appUrl(`/api/stats?what=${what}`))
}

export async function createPlace(place) {
	await http.post(appUrl('/api/stats/places'), place)
}

export async function updatePlace(id, place) {
	await http.put(appUrl(`/api/stats/places/${id}`), place)
}

export async function deletePlace(id) {
	await http.delete(appUrl(`/api/stats/places/${id}`))
}
