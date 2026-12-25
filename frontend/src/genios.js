// Link „Bei Genios suchen“: öffnet die Suche der GENIOS eBib einer Bibliothek,
// für die der Nutzer einen Ausweis hat, im Browser. Die Anmeldung macht der Nutzer
// selbst, Merlin kennt die Bibliotheks-Zugangsdaten nicht und ruft nichts ab.
// Gegenstück in merlin-ios: Sources/MerlinShared/GeniosSearch.swift.

// Nur an GENIOS-Adressen verlinken, egal was die Liste vom Server enthält.
const GENIOS_HOST = /^[a-z0-9-]+\.genios\.de$/

// Websites mit Bezahlschranke der Titel, die die VÖBB über Genios anbietet
// (https://www.voebb.de/online-zeitschriften, Stand Dezember 2026).
// Subdomains zählen mit.
// Frei lesbare Seiten (taz.de, focus.de, bunte.de, rollingstone.de,
// boerse-online.de, brandeins.de) fehlen absichtlich.
export const GENIOS_DOMAINS = [
	'abendblatt.de', 'augsburger-allgemeine.de', 'berliner-kurier.de', 'berliner-zeitung.de',
	'bz-berlin.de', 'cicero.de', 'faz.net',
	'handelsblatt.com', 'heise.de', 'ksta.de', 'maz-online.de',
	'monde-diplomatique.de', 'morgenpost.de', 'noz.de', 'nzz.ch', 'pnp.de',
	'rp-online.de', 'spiegel.de', 'stern.de', 'sueddeutsche.de', 'tagesspiegel.de',
	'thueringer-allgemeine.de', 'waz.de', 'welt.de', 'wiwo.de', 'zeit.de',
]

// Online- und Druckausgabe erscheinen oft an verschiedenen Tagen.
const DAYS_AROUND = 7

// Keine Personen: solche Autorenangaben taugen nicht als Suchbegriff.
const NOT_A_PERSON = /(^|[^\p{L}])(redaktion|redaktionsnetzwerk|dpa|afp|reuters|kna|epd|sid|ap|online|newsroom|team|agenturen)($|[^\p{L}])/iu

const STOPWORDS = new Set([
	'aber', 'alle', 'allen', 'alles', 'auch', 'dabei', 'damit', 'dann', 'dass', 'dein', 'deine',
	'denn', 'dieser', 'diese', 'diesem', 'diesen', 'dieses', 'doch', 'durch', 'einem', 'einen',
	'einer', 'eines', 'etwas', 'gegen', 'haben', 'heute', 'ihre', 'ihren', 'immer', 'jetzt',
	'kann', 'kommt', 'können', 'mehr', 'muss', 'müssen', 'nach', 'nicht', 'noch', 'ohne',
	'schon', 'sein', 'seine', 'seinen', 'sich', 'sind', 'soll', 'sollen', 'über', 'unter',
	'viele', 'warum', 'weil', 'wenn', 'werden', 'wieder', 'will', 'wird', 'wollen', 'zwischen',
])

function hostOf(url) {
	try {
		const parsed = new URL(url)
		if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') return null
		return parsed.hostname.toLowerCase()
	} catch {
		return null
	}
}

function isWithin(host, domain) {
	const base = domain.startsWith('_.') ? domain.slice(2) : domain
	return host === base || host.endsWith(`.${base}`)
}

function authorName(article) {
	const names = Array.isArray(article.authors) && article.authors.length > 0
		? article.authors.map(a => a?.name)
		: [article.author]
	const site = (article.siteName || '').trim().toLowerCase()
	for (const raw of names) {
		const name = String(raw || '')
			.replace(/^\s*(von|by)\s+/i, '')
			.split(/,|;|&|\/|\||\s+und\s+|\s+and\s+/i)[0]
			.replace(/["()]/g, '')
			.replace(/\s+/g, ' ')
			.trim()
		// Ein einzelnes Wort ist meist ein Kürzel und trifft zu viel.
		if (!name.includes(' ') || /\d/.test(name) || NOT_A_PERSON.test(name)) continue
		if (site && name.toLowerCase().includes(site)) continue
		return name
	}
	return null
}

// Die drei längsten aussagekräftigen Wörter der Überschrift, in Lesereihenfolge.
function titleWords(article) {
	// „Überschrift - DER SPIEGEL“: den Namen der Seite nicht mitsuchen.
	const title = String(article.title || '').replace(/\s+[-–—|]\s+[^-–—|]*$/, '')
	const words = title.match(/[\p{L}\p{N}]+(-[\p{L}\p{N}]+)*/gu) || []
	return words
		.map((word, index) => ({ word, index }))
		.filter(({ word }) => word.length >= 4 && !STOPWORDS.has(word.toLowerCase()))
		.sort((a, b) => b.word.length - a.word.length || a.index - b.index)
		.slice(0, 3)
		.sort((a, b) => a.index - b.index)
		.map(({ word }) => word)
}

// „from_TT.MM.JJJJ“, um offset Tage gegenüber dem Kalendertag der Angabe verschoben.
function dateFilter(prefix, isoDay, offset) {
	const date = new Date(`${isoDay}T00:00:00Z`)
	date.setUTCDate(date.getUTCDate() + offset)
	const [year, month, day] = date.toISOString().slice(0, 10).split('-')
	return `${prefix}_${day}.${month}.${year}`
}

/**
 * Die angehakten Bibliotheken in der Reihenfolge der Liste.
 *
 * @param {string|string[]} setting Einstellung geniosLibraries (JSON-Array von IDs)
 * @param {Array<{id: string, name: string, host: string}>} libraries alle Bibliotheken
 * @return {Array<{id: string, name: string, host: string}>}
 */
export function selectedGeniosLibraries(setting, libraries) {
	let ids = setting
	if (!Array.isArray(ids)) {
		try {
			ids = JSON.parse(setting || '[]')
		} catch {
			return []
		}
	}
	if (!Array.isArray(ids)) return []
	return libraries.filter(library => ids.includes(library.id))
}

/**
 * Such-Link für einen Artikel, oder null: keine Bibliothek, Website nicht bei
 * Genios, eigene Zugangsdaten für sie vorhanden, oder nichts zum Suchen.
 *
 * @param {object} article Artikel im Wire-Format (url, title, author, authors, siteName, publishedAt)
 * @param {string[]} loginDomains Domains mit funktionierendem eigenem Login
 * @param {string} libraryHost Genios-Adresse der Bibliothek, z.B. bib-voebb.genios.de
 * @return {?string}
 */
export function geniosSearchUrl(article, loginDomains, libraryHost) {
	if (!GENIOS_HOST.test(libraryHost || '')) return null
	const host = hostOf(article?.url)
	if (!host || !GENIOS_DOMAINS.some(domain => isWithin(host, domain))) return null
	if (loginDomains.some(domain => isWithin(host, domain))) return null

	const author = authorName(article)
	const query = author ? `"${author}"` : titleWords(article).join(' ')
	if (!query) return null

	let url = `https://${libraryHost}/searchResult/Alle?requestText=${encodeURIComponent(query)}`
	const day = /^\d{4}-\d{2}-\d{2}/.exec(article.publishedAt || '')?.[0]
	if (day && !Number.isNaN(Date.parse(day))) {
		url += `&date=${dateFilter('from', day, -DAYS_AROUND)}&date=${dateFilter('to', day, DAYS_AROUND)}`
	}
	return url
}
