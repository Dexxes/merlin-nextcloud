// Link „Bei Genios suchen“: öffnet die Suche der GENIOS eBib über den Zugang
// der Berliner Bibliotheken (VÖBB) im Browser. Die Anmeldung macht der Nutzer
// selbst, Merlin kennt die Bibliotheks-Zugangsdaten nicht und ruft nichts ab.
// Gegenstück in merlin-ios: Sources/MerlinShared/GeniosSearch.swift.

const SEARCH_URL = 'https://bib-voebb.genios.de/searchResult/Alle'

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
 * Such-Link für einen Artikel, oder null: Website nicht bei Genios, eigene
 * Zugangsdaten für sie vorhanden, oder nichts zum Suchen.
 *
 * @param {object} article Artikel im Wire-Format (url, title, author, authors, siteName, publishedAt)
 * @param {string[]} loginDomains Domains mit funktionierendem eigenem Login
 * @return {?string}
 */
export function geniosSearchUrl(article, loginDomains = []) {
	const host = hostOf(article?.url)
	if (!host || !GENIOS_DOMAINS.some(domain => isWithin(host, domain))) return null
	if (loginDomains.some(domain => isWithin(host, domain))) return null

	const author = authorName(article)
	const query = author ? `"${author}"` : titleWords(article).join(' ')
	if (!query) return null

	let url = `${SEARCH_URL}?requestText=${encodeURIComponent(query)}`
	const day = /^\d{4}-\d{2}-\d{2}/.exec(article.publishedAt || '')?.[0]
	if (day && !Number.isNaN(Date.parse(day))) {
		url += `&date=${dateFilter('from', day, -DAYS_AROUND)}&date=${dateFilter('to', day, DAYS_AROUND)}`
	}
	return url
}
