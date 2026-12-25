// Prüft den Such-Link „Bei Genios suchen“ (src/genios.js).
//
// Aufruf: node frontend/tools/test-genios.mjs
import assert from 'node:assert/strict'
import { geniosSearchUrl as searchUrl, selectedGeniosLibraries } from '../src/genios.js'

const base = 'https://bib-voebb.genios.de/searchResult/Alle?requestText='
const geniosSearchUrl = (a, loginDomains = [], host = 'bib-voebb.genios.de') => searchUrl(a, loginDomains, host)
const article = {
	url: 'https://www.welt.de/wirtschaft/article1/Die-naechste-wirre-Idee.html',
	title: 'Mietkauf à la Jusos: Die nächste wirre Idee',
	author: 'Michael Höfling',
	siteName: 'WELT',
	publishedAt: '2026-12-08T06:30:00+01:00',
}

// Autor in Anführungszeichen, eine Woche davor und danach
assert.equal(geniosSearchUrl(article),
	`${base}%22Michael%20H%C3%B6fling%22&date=from_01.12.2026&date=to_15.12.2026`)

// Jahreswechsel
assert.match(geniosSearchUrl({ ...article, publishedAt: '2026-12-29T10:00:00+00:00' }),
	/date=from_22\.12\.2026&date=to_05\.01\.2027$/)

// ohne Datum kein Zeitraum
assert.equal(geniosSearchUrl({ ...article, publishedAt: null }), `${base}%22Michael%20H%C3%B6fling%22`)

// authors geht vor author, nur der erste Name
assert.match(geniosSearchUrl({ ...article, authors: [{ name: 'Von Anna Muster und Ben Beispiel' }] }),
	/requestText=%22Anna%20Muster%22&/)

// Agentur, Redaktion oder Kürzel: Wörter aus der Überschrift
for (const author of ['dpa', 'WELT Redaktion', 'mh', null]) {
	const url = new URL(geniosSearchUrl({ ...article, author }))
	assert.equal(url.searchParams.get('requestText'), 'Mietkauf Jusos nächste', String(author))
}

// Name der Seite am Ende der Überschrift wird nicht mitgesucht
assert.equal(new URL(geniosSearchUrl({ ...article, author: null, title: 'Streit um Mietendeckel - DER SPIEGEL' }))
	.searchParams.get('requestText'), 'Streit Mietendeckel')

// Subdomain zählt, fremde Domain nicht
assert.ok(geniosSearchUrl({ ...article, url: 'https://sz-magazin.sueddeutsche.de/a' }))
assert.equal(geniosSearchUrl({ ...article, url: 'https://example.org/a' }), null)
assert.equal(geniosSearchUrl({ ...article, url: 'https://notwelt.de/a' }), null)
assert.equal(geniosSearchUrl({ ...article, url: 'merlin-file:1' }), null)

// frei lesbar
assert.equal(geniosSearchUrl({ ...article, url: 'https://taz.de/a' }), null)

// eigener Login für die Website
assert.equal(geniosSearchUrl(article, ['welt.de']), null)
assert.ok(geniosSearchUrl(article, ['tagesspiegel.de']))

// nichts zum Suchen
assert.equal(geniosSearchUrl({ ...article, author: null, title: '' }), null)

// Adresse der gewählten Bibliothek; ohne Bibliothek oder mit fremder Adresse kein Link
assert.match(geniosSearchUrl(article, [], 'bib-muenchen.genios.de'), /^https:\/\/bib-muenchen\.genios\.de\/searchResult\/Alle\?/)
assert.equal(searchUrl(article, [], undefined), null)
assert.equal(searchUrl(article, [], 'genios.de.example.org'), null)

// Auswahl aus der Einstellung
const libraries = [{ id: 'a', name: 'A', host: 'a.genios.de' }, { id: 'b', name: 'B', host: 'b.genios.de' }]
assert.deepEqual(selectedGeniosLibraries('["b","x"]', libraries), [libraries[1]])
for (const setting of [undefined, '', '[]', 'kaputt', '{}']) {
	assert.deepEqual(selectedGeniosLibraries(setting, libraries), [], String(setting))
}

console.log('genios: ok')
