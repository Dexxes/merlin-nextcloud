import { appUrl, http } from '../platform/index.js'

const base = '/api/transfer'
// Stückgröße des Uploads: klein genug für jede Upload-Grenze.
const CHUNK = 512 * 1024

/** @returns {Promise<Array<{id: string, label: string, extension: string, importExtension: ?string, import: boolean, export: boolean, experimental: boolean}>>} */
export async function listTransferFormats() {
	const { data } = await http.get(appUrl(`${base}/formats`))
	return data
}

/**
 * Lädt die Datei stückweise hoch, ohne sie zu lesen (das macht der Server).
 *
 * @param {File} file
 * @param {(percent: number) => void} onProgress
 * @return {Promise<string>} ID des Imports
 */
export async function uploadImport(file, onProgress) {
	const { data } = await http.post(appUrl(`${base}/import`))
	for (let offset = 0; offset < file.size; offset += CHUNK) {
		await http.post(appUrl(`${base}/import/${data.id}/chunk`) + `?offset=${offset}`, file.slice(offset, offset + CHUNK), {
			headers: { 'Content-Type': 'application/octet-stream' },
		})
		onProgress(Math.min(100, Math.round((offset + CHUNK) / file.size * 100)))
	}
	return data.id
}

export async function analyzeImport(id) {
	const { data } = await http.post(appUrl(`${base}/import/${id}/analyze`))
	return data
}

export async function runImport(id, offset) {
	const { data } = await http.post(appUrl(`${base}/import/${id}/run`), { offset })
	return data
}

export async function cancelImport() {
	await http.delete(appUrl(`${base}/import`))
}

/**
 * Holt den Text eines importierten Artikels und wartet, bis der Server fertig
 * ist, damit die Seiten nacheinander abgerufen werden.
 *
 * @param {number} articleId
 * @return {Promise<boolean>} ob der Artikel jetzt Inhalt hat
 */
export async function fetchImportedContent(articleId) {
	let { data } = await http.post(appUrl(`/api/articles/${articleId}/retry-extraction`), { keepImported: true })
	for (let i = 0; data.isProcessing && i < 150; i++) {
		await new Promise(resolve => setTimeout(resolve, 1000))
		data = (await http.get(appUrl(`/api/articles/${articleId}`))).data
	}
	return !!data.content
}

export function exportUrl(format) {
	return appUrl(`${base}/export`) + `?format=${encodeURIComponent(format)}`
}
