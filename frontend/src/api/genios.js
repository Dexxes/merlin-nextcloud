import { appUrl, http } from '../platform/index.js'

/** @returns {Promise<Array<{id: string, name: string, host: string}>>} */
export async function listGeniosLibraries() {
	const { data } = await http.get(appUrl('/api/genios-libraries'))
	return data.libraries
}
