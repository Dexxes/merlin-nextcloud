// Meldet Lesesitzungen und Orte an die Lesestatistik. Orte nur, wenn in diesem
// Browser eingeschaltet (Statistik-Seite), dann mit der höchsten verfügbaren
// Genauigkeit.
import { sendStatsEvents } from './api/stats.js'

const LOCATION_KEY = 'merlin_stats_location'

/** Ohne Eingabe, Vorlesen oder Wiedergabe so lange gilt niemand als lesend. */
const IDLE_MS = 3 * 60 * 1000

export function locationEnabled() {
	return localStorage.getItem(LOCATION_KEY) === '1'
}

export function setLocationEnabled(enabled) {
	if (enabled) {
		localStorage.setItem(LOCATION_KEY, '1')
	} else {
		localStorage.removeItem(LOCATION_KEY)
	}
}

export function context() {
	return { client: 'web', tzOffset: -new Date().getTimezoneOffset() }
}

/** @return {Promise<{lat: number, lon: number, accuracy: number}|null>} */
export function currentLocation() {
	if (!locationEnabled() || !navigator.geolocation) return Promise.resolve(null)
	return new Promise((resolve) => {
		navigator.geolocation.getCurrentPosition(
			({ coords }) => resolve({ lat: coords.latitude, lon: coords.longitude, accuracy: coords.accuracy }),
			() => resolve(null),
			{ enableHighAccuracy: true, maximumAge: 30000, timeout: 20000 },
		)
	})
}

/** Ort zu einem gerade gespeicherten oder archivierten Artikel nachreichen. */
export async function reportLocation(articleId, eventType) {
	const location = await currentLocation()
	if (!location) return
	await sendStatsEvents([{ type: 'locate', eventType, articleId, context: location }]).catch(() => {})
}

/**
 * Eine Lesesitzung eines Artikels im Reader: zählt die Zeit, in der der Tab
 * sichtbar ist und etwas passiert. stop() meldet sie.
 *
 * @param {number} articleId
 * @param {() => number} progress aktueller Lesefortschritt 0..1
 * @param {() => boolean} playing ob vorgelesen oder etwas abgespielt wird
 */
export function startReading(articleId, progress, playing) {
	let seconds = 0
	let lastActivity = Date.now()
	let startedAt = Date.now()
	let location = currentLocation()
	let stopped = false
	const activity = () => { lastActivity = Date.now() }
	const events = ['scroll', 'pointerdown', 'pointermove', 'keydown', 'touchstart']
	events.forEach(name => window.addEventListener(name, activity, { capture: true, passive: true }))

	const timer = setInterval(() => {
		if (playing()) activity()
		if ((document.visibilityState === 'visible' && Date.now() - lastActivity < IDLE_MS) || playing()) {
			seconds += 1
		}
	}, 1000)

	const flush = async () => {
		const duration = seconds
		const event = {
			type: 'read',
			articleId,
			duration,
			progress: progress(),
			key: `web-${articleId}-${startedAt}`,
			context: { ...context(), occurredAt: Math.floor(startedAt / 1000) },
		}
		const pending = location
		seconds = 0
		startedAt = Date.now()
		location = currentLocation()
		if (duration < 3) return
		Object.assign(event.context, await pending)
		await sendStatsEvents([event]).catch(() => {})
	}
	const onVisibility = () => {
		if (document.visibilityState === 'hidden' && !playing()) flush()
	}
	document.addEventListener('visibilitychange', onVisibility)

	return {
		stop() {
			if (stopped) return
			stopped = true
			clearInterval(timer)
			events.forEach(name => window.removeEventListener(name, activity, { capture: true }))
			document.removeEventListener('visibilitychange', onVisibility)
			flush()
		},
	}
}
