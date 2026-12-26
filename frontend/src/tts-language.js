/**
 * Sprache eines Artikels für das Vorlesen. iOS nutzt dafür NLLanguageRecognizer;
 * im Browser gibt es nichts Vergleichbares, deshalb zählt diese Erkennung die
 * häufigsten Wörter der fünf Sprachen, die der Vorlesedienst kennt.
 */
const STOPWORDS = {
	de: 'der die das und ist nicht ein eine mit von für auf den dem des im auch sich zu sind wird bei nach wie noch über aus dass ich er sie es als oder aber',
	en: 'the and is of to in that it for with on was are this be as at by from have has not but they his her you we an or which will',
	es: 'el la los las y es de que en un una por con para del se no al lo como más pero sus su este esta son fue',
	fr: 'le la les et est de des que en un une pour dans sur avec pas au aux ce cette qui ne il elle sont plus mais ou du',
	it: 'il lo la gli le e è di che in un una per con del della non si al dei sono più ma come anche nel alla questo questa',
}

const WORDS = Object.fromEntries(
	Object.entries(STOPWORDS).map(([lang, words]) => [lang, new Set(words.split(' '))]),
)

/**
 * @param {string} text Reintext oder HTML
 * @param {string} [fallback] Sprache, wenn der Text nichts hergibt (z.B. die der Oberfläche)
 * @return {'de'|'en'|'es'|'fr'|'it'}
 */
export function detectLanguage(text, fallback = 'de') {
	const tokens = String(text || '')
		.replace(/<[^>]*>/g, ' ')
		.slice(0, 4000)
		.toLowerCase()
		.match(/\p{L}+/gu) || []
	let best = null
	let bestHits = 0
	for (const [lang, words] of Object.entries(WORDS)) {
		const hits = tokens.reduce((sum, token) => sum + (words.has(token) ? 1 : 0), 0)
		if (hits > bestHits) {
			best = lang
			bestHits = hits
		}
	}
	if (best) return best
	const prefix = String(fallback || '').slice(0, 2).toLowerCase()
	return WORDS[prefix] ? prefix : 'de'
}
