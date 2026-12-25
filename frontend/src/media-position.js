/**
 * Wiedergabeposition von Audio und Video: lokal (localStorage) und auf dem
 * Server, der neuere Zeitstempel gewinnt (wie bei der Leseposition).
 * 0 = von vorn.
 */
import { getArticle, updateMediaPosition } from './api/articles.js'

// Während der Wiedergabe höchstens so oft zum Server.
const PUSH_INTERVAL_MS = 15000
const SAVE_STEP_SECONDS = 5

/**
 * Position, die sich zu merken lohnt: ganz am Anfang und kurz vor dem Ende 0.
 *
 * @param {number} seconds aktueller Stand
 * @param {number} [duration] Länge, falls bekannt
 * @return {number}
 */
export function resumableSeconds(seconds, duration) {
	if (!Number.isFinite(seconds) || seconds <= 1) return 0
	if (Number.isFinite(duration) && duration > 0 && seconds > duration - 5) return 0
	return seconds
}

/**
 * @param {object} article Artikel, mit dem der Reader geöffnet wurde
 * @param {?string} [media] URL eines Players mitten im Text; ohne = Aufmacher
 * @param {function(): Promise<object>} [fetchArticle] lädt den Artikel frisch
 * @return {{load: function(): Promise<number>, save: function(number, boolean=): void}}
 */
export function createPositionSync(article, media = null, fetchArticle = () => getArticle(article.id)) {
	const { id } = article
	const key = media ? `merlin_media_${id}_${media}` : `merlin_media_${id}`
	const serverState = server => media
		? server.inlineMediaPositions?.[media] ?? { position: 0, updatedAt: 0 }
		: { position: server.mediaPosition, updatedAt: server.mediaUpdatedAt }
	let saved = null
	let pushedAt = 0
	let pushedPosition = null

	const readLocal = () => {
		try {
			return JSON.parse(localStorage.getItem(key)) || { position: 0, updatedAt: 0 }
		} catch {
			return { position: 0, updatedAt: 0 }
		}
	}

	return {
		async load() {
			// Frisch laden: die Liste, aus der der Artikel kommt, kann älter
			// sein als der Stand eines anderen Geräts.
			const server = serverState(await fetchArticle().catch(() => article))
			const local = readLocal()
			const newest = (server.updatedAt || 0) > local.updatedAt
				? server.position || 0
				: local.position
			saved = newest
			pushedPosition = newest
			return newest
		},

		save(position, flush = false) {
			const changed = saved === null || Math.abs(position - saved) >= SAVE_STEP_SECONDS || (position === 0) !== (saved === 0)
			if (!changed && !(flush && position !== pushedPosition)) return
			saved = position
			const now = Date.now()
			localStorage.setItem(key, JSON.stringify({ position, updatedAt: now }))
			if (!flush && now - pushedAt < PUSH_INTERVAL_MS) return
			pushedAt = now
			pushedPosition = position
			updateMediaPosition(id, position, now, media).catch(() => {
				// Der lokale Stand bleibt; der nächste Speicherpunkt versucht es erneut.
				pushedPosition = null
			})
		},
	}
}

const YOUTUBE_HOSTS = ['www.youtube-nocookie.com', 'www.youtube.com']

/**
 * @param {string} url Embed-URL
 * @param {number} startAt Startposition in Sekunden
 * @param {string} origin Origin der einbettenden Seite
 * @return {string} bei YouTube mit JS-API und Startzeit, sonst unverändert
 */
export function youtubeEmbedUrl(url, startAt, origin) {
	try {
		const parsed = new URL(url)
		if (!YOUTUBE_HOSTS.includes(parsed.hostname)) return url
		parsed.searchParams.set('enablejsapi', '1')
		parsed.searchParams.set('origin', origin)
		if (startAt > 0) parsed.searchParams.set('start', String(Math.floor(startAt)))
		return parsed.toString()
	} catch {
		return url
	}
}

/**
 * @param {MessageEvent} event Nachricht des eingebetteten Players
 * @return {?{currentTime: (number|undefined), duration: (number|undefined), playerState: (number|undefined)}}
 */
export function youtubeMessageState(event) {
	if (!YOUTUBE_HOSTS.some(host => event.origin === `https://${host}`) || typeof event.data !== 'string') return null
	try {
		const { event: type, info } = JSON.parse(event.data)
		if ((type !== 'infoDelivery' && type !== 'initialDelivery') || !info) return null
		const state = {}
		for (const name of ['currentTime', 'duration', 'playerState']) {
			if (typeof info[name] === 'number') state[name] = info[name]
		}
		return state
	} catch {
		return null
	}
}
