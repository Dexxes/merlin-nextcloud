/**
 * Öffnet den Druckdialog. Lazy geladene Bilder (z. B. Autorenfotos) werden
 * vorher angestoßen, damit sie im Ausdruck nicht fehlen.
 *
 * @param {HTMLElement|null} root Container des Artikels
 */
export async function printArticle(root) {
	const images = [...(root?.querySelectorAll('img') ?? [])]
	images.forEach(img => { img.loading = 'eager' })
	const loaded = Promise.all(images.map(img => img.decode().catch(() => {})))
	// Höchstens kurz warten: ein hängendes Bild soll den Dialog nicht aufhalten.
	await Promise.race([loaded, new Promise(resolve => setTimeout(resolve, 3000))])
	window.print()
}
