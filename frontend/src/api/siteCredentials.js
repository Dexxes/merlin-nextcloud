import { appUrl, http } from '../platform/index.js'

const base = '/api/user/site-credentials'

// Domainnamen enthalten Punkte, siehe api/userContentFilters.js für die
// gleiche Begründung (Nextclouds Router schneidet sonst am Punkt ab).
function domainUrl(domain) {
	return appUrl(`${base}/${encodeURIComponent(domain)}`)
}

/**
 * @returns {Promise<{credentials: Array<{domain: string, status: string, lastLoginAt: ?string}>, availableDomains: string[], sharingEnabled: boolean, shares: Array<{id: number, domain: string, name: string}>, sharedWithMe: Array<{id: number, domain: string, owner: string, usable: boolean}>}>}
 */
export async function listSiteCredentials() {
	const { data } = await http.get(appUrl(base))
	return data
}

/**
 * Speichert Zugangsdaten für eine Domain und führt sofort einen Login-Versuch
 * aus. Bei falschem Passwort antwortet der Server mit 401 und
 * { message, reason } – die Zugangsdaten sind trotzdem gespeichert, damit ein
 * späterer automatischer Retry ohne erneute Eingabe funktioniert.
 */
export async function saveSiteCredential(domain, username, password) {
	const { data } = await http.put(domainUrl(domain), { username, password })
	return data
}

export async function deleteSiteCredential(domain) {
	const { data } = await http.delete(domainUrl(domain))
	return data
}

/**
 * Gibt das eigene Login für ein anderes Konto frei (Anmeldename oder E-Mail).
 * Antwortet bei Ablehnung mit { reason }.
 */
export async function shareSiteCredential(domain, recipient) {
	const { data } = await http.post(`${domainUrl(domain)}/shares`, { recipient })
	return data
}

/** Freigabe zurücknehmen (Inhaber) oder entfernen (Empfänger). */
export async function deleteSiteShare(id) {
	const { data } = await http.delete(appUrl(`/api/user/site-credential-shares/${id}`))
	return data
}

export async function getAdminSiteSharing() {
	const { data } = await http.get(appUrl('/api/admin/site-sharing'))
	return data.enabled
}

export async function saveAdminSiteSharing(enabled) {
	const { data } = await http.put(appUrl('/api/admin/site-sharing'), { enabled })
	return data.enabled
}
