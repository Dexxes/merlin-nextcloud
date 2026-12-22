// Replacement for the unmaintained axios-retry, see ../README.md.
// @nextcloud/files imports these names; Merlin never runs that code.
export default function axiosRetry() {
	console.warn('axios-retry is stubbed (frontend/stubs): failed requests are not retried')
}
export const exponentialDelay = () => 0
export const isNetworkOrIdempotentRequestError = () => false
