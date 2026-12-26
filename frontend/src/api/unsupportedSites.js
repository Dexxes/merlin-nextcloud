/**
 * Domain der URL, wenn sie in der Liste aus GET /api/unsupported-sites steht,
 * sonst null. Gleicht ab wie ContentFilterRepository::isUnsupportedDomain():
 * ohne "www.", exakt oder über einen Wildcard-Eintrag "_.<eltern-domain>".
 */
export function matchUnsupportedDomain(articleUrl, domains) {
	let host
	try {
		host = new URL(articleUrl).hostname.toLowerCase().replace(/^www\./, '')
	} catch {
		return null
	}
	const labels = host.split('.')
	const candidates = [host]
	for (let i = 1; i < labels.length - 1; i++) {
		candidates.push('_.' + labels.slice(i).join('.'))
	}
	return Array.isArray(domains) && candidates.some((c) => domains.includes(c)) ? host : null
}
