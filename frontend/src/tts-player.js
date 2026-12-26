/**
 * Vorlesen im Web-Client: ein einziges <audio>-Element für die ganze App, damit
 * die Wiedergabe beim Verlassen des Readers weiterläuft (wie PiperAudioService
 * in iOS). Der Browser spielt den MP3-Stream von /api/articles/{id}/tts direkt
 * ab, die Anmeldung läuft über das Session-Cookie.
 */
import { reactive } from 'vue'
import { appUrl } from './platform/index.js'
import { detectLanguage } from './tts-language.js'

export const ttsState = reactive({
	/** null = nichts geladen, sonst 'loading' | 'playing' | 'paused' | 'error' */
	status: null,
	article: null,
	elapsed: 0,
	/** Sekunden; bis der Stream vollständig ist, eine Schätzung (oder 0) */
	duration: 0,
})

let audio = null
let estimate = 0

function release() {
	if (!audio) return
	const old = audio
	audio = null
	old.pause()
	// Ohne src und load() bliebe die Verbindung offen und der Vorlesedienst belegt.
	old.removeAttribute('src')
	old.load()
}

export function stopReading() {
	release()
	if ('mediaSession' in navigator && ttsState.article) navigator.mediaSession.metadata = null
	Object.assign(ttsState, { status: null, article: null, elapsed: 0, duration: 0 })
}

/**
 * Muss direkt aus einem Klick aufgerufen werden, sonst blockiert der Browser
 * die Wiedergabe.
 *
 * @param {object} article
 */
export function startReading(article) {
	stopReading()

	const lang = detectLanguage(
		`${article.title || ''} ${article.excerpt || ''} ${article.content || ''}`,
		document.documentElement.lang,
	)
	// Wie in iOS: Lesezeit × 0,7, bis die echte Länge bekannt ist.
	estimate = article.readingTime > 0 ? article.readingTime * 60 * 0.7 : 0

	// Laufende Artikel-Audios/-Videos anhalten (nur eine Tonquelle).
	document.querySelectorAll('audio, video').forEach(el => { if (!el.muted) el.pause() })

	const el = new Audio()
	audio = el
	Object.assign(ttsState, { status: 'loading', article, elapsed: 0, duration: estimate })

	const on = (event, handler) => el.addEventListener(event, () => { if (audio === el) handler() })
	on('playing', () => { ttsState.status = 'playing' })
	on('pause', () => { if (!el.ended && ttsState.status !== 'error') ttsState.status = 'paused' })
	on('timeupdate', () => {
		ttsState.elapsed = el.currentTime
		updateDuration(el)
	})
	on('durationchange', () => updateDuration(el))
	on('ended', stopReading)
	on('error', fail)

	el.src = appUrl(`/api/articles/${article.id}/tts?lang=${lang}`)
	play(el)

	if ('mediaSession' in navigator && window.MediaMetadata) {
		navigator.mediaSession.metadata = new window.MediaMetadata({
			title: article.title || '',
			artist: article.siteName || '',
		})
	}
}

function updateDuration(el) {
	ttsState.duration = Number.isFinite(el.duration) && el.duration > 0
		? el.duration
		: Math.max(estimate, el.currentTime)
}

function fail() {
	release()
	ttsState.status = 'error'
}

function play(el) {
	el.play().catch((error) => {
		if (audio !== el) return
		// Autoplay-Sperre: der Play-Knopf im Player startet dann.
		if (error?.name === 'NotAllowedError') ttsState.status = 'paused'
		else if (error?.name !== 'AbortError') fail()
	})
}

export function toggleReading() {
	if (!audio) return
	if (audio.paused) play(audio)
	else audio.pause()
}

// Startet ein Audio oder Video im Artikel, pausiert das Vorlesen. Das
// Vorlese-Element selbst hängt nicht im DOM und löst hier nichts aus.
if (typeof document !== 'undefined') {
	document.addEventListener('play', (event) => {
		if (audio && !event.target.muted) audio.pause()
	}, true)
}
