import { appUrl, http } from '../platform/index.js'
import { matchUnsupportedDomain } from './unsupportedSites.js'
import { context, reportLocation } from '../stats-tracker.js'

export async function getCounts() {
	const url = appUrl('/api/articles/counts')
	const response = await http.get(url)
	return response.data
}

export async function getArticles(filters = {}) {
	const params = new URLSearchParams()

	if (filters.isRead !== null && filters.isRead !== undefined) {
		params.append('isRead', filters.isRead)
	}
	if (filters.isFavorite !== null && filters.isFavorite !== undefined) {
		params.append('isFavorite', filters.isFavorite)
	}
	if (filters.isArchived !== null && filters.isArchived !== undefined) {
		params.append('isArchived', filters.isArchived)
	}
	if (filters.tagId) {
		params.append('tagId', filters.tagId)
	}
	if (filters.category) {
		params.append('category', filters.category)
	}
	if (filters.contentType) {
		params.append('contentType', filters.contentType)
	}

	const url = appUrl(`/api/articles?${params.toString()}`)
	const response = await http.get(url)
	return response.data
}

export async function getArticle(id) {
	const url = appUrl(`/api/articles/${id}`)
	const response = await http.get(url)
	return response.data
}

// Löst die Audio-/Video-Quelle eines Artikels auf, siehe
// MediaResolverService (Backend). Antwort ist { available: false } statt
// eines Fehlers, wenn sich nichts abspielen lässt, sonst
// { available: true, kind, delivery, variants, defaultIndex }.
export async function resolveMedia(id) {
	const url = appUrl(`/api/articles/${id}/media`)
	const response = await http.get(url)
	return response.data
}

// Domains aus content-filters/$unsupported.xml. Für sie geht gar keine
// Hinzufügen-Anfrage raus. Scheitert der Abruf, prüft der Server.
async function unsupportedDomain(articleUrl) {
	try {
		const { data } = await http.get(appUrl('/api/unsupported-sites'))
		return matchUnsupportedDomain(articleUrl, data.domains)
	} catch {
		return null
	}
}

export async function createArticle(articleUrl, tagIds = []) {
	const domain = await unsupportedDomain(articleUrl)
	if (domain) {
		// Gleiche Form wie die Server-Antwort HTTP 422.
		const error = new Error('unsupported_site')
		error.response = { status: 422, data: { error: 'unsupported_site', domain } }
		throw error
	}
	const url = appUrl('/api/articles')
	const response = await http.post(url, {
		url: articleUrl,
		tagIds,
		// Fängt, was die Liste hier nicht sieht (z. B. Kurzlinks): der Server
		// antwortet dann mit HTTP 422 statt einen leeren Artikel anzulegen.
		rejectUnsupported: true,
		context: context(),
	})
	reportLocation(response.data.id, 'save')
	return response.data
}

export async function updateArticle(id, data) {
	const url = appUrl(`/api/articles/${id}`)
	const response = await http.put(url, data)
	return response.data
}

/**
 * Benennt die Datei eines Eintrags aus „Merlin Dateien“ um (Name ohne Endung,
 * die Endung bleibt). Liefert den neu aufgebauten Eintrag; 409 = Name vergeben.
 */
export async function renameFile(id, name) {
	const url = appUrl(`/api/articles/${id}/file-name`)
	const response = await http.put(url, { name })
	return response.data
}

export async function deleteArticle(id) {
	const url = appUrl(`/api/articles/${id}`)
	const response = await http.delete(url)
	return response.data
}

export async function toggleRead(id) {
	const url = appUrl(`/api/articles/${id}/read`)
	const response = await http.put(url)
	return response.data
}

export async function toggleFavorite(id) {
	const url = appUrl(`/api/articles/${id}/favorite`)
	const response = await http.put(url)
	return response.data
}

export async function toggleArchive(id) {
	const url = appUrl(`/api/articles/${id}/archive`)
	const response = await http.put(url, { context: context() })
	if (response.data.isArchived) reportLocation(id, 'archive')
	return response.data
}

/**
 * Speichert die geräteübergreifende Leseposition (Fraktion 0..1) plus einen
 * Client-Zeitstempel (Epoch-Millis) für die Last-Write-Wins-Auflösung.
 *
 * @param {number} id Artikel-ID
 * @param {number} progress Lesefortschritt 0..1
 * @param {number} updatedAt Epoch-Millis dieses Schreibvorgangs
 * @return {Promise<object>} { scrollProgress, scrollUpdatedAt }
 */
export async function updateProgress(id, progress, updatedAt) {
	const url = appUrl(`/api/articles/${id}/progress`)
	const response = await http.put(url, { progress, updatedAt })
	return response.data
}

/**
 * Speichert die geräteübergreifende Wiedergabeposition von Audio/Video.
 *
 * @param {number} id Artikel-ID
 * @param {number} position Sekunden, 0 = von vorn
 * @param {number} updatedAt Epoch-Millis dieses Schreibvorgangs
 * @param {?string} [media] URL eines Players mitten im Text; ohne = Aufmacher
 * @return {Promise<object>} { mediaPosition, mediaUpdatedAt, inlineMediaPositions }
 */
export async function updateMediaPosition(id, position, updatedAt, media = null) {
	const url = appUrl(`/api/articles/${id}/media-position`)
	const response = await http.put(url, media ? { position, updatedAt, media } : { position, updatedAt })
	return response.data
}

export async function searchArticles(query) {
	const url = appUrl('/api/articles/search')
	const response = await http.get(url, { params: { query } })
	return response.data
}

export async function exportHtml(id) {
	const url = appUrl(`/api/articles/${id}/export/html`)
	window.location.href = url
}
