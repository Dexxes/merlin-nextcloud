<template>
	<div ref="map" class="stats-map" role="region" :aria-label="t('merlin', 'Map of your places')" />
</template>

<script>
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'

// Kacheln von tile.openstreetmap.org, Nutzungsregeln: https://operations.osmfoundation.org/policies/tiles/
// Sie verlangen einen Referer; die Standalone-Seiten setzen sonst `no-referrer`, deshalb hier je
// Kachel nur die Herkunft (Server-Adresse, kein Pfad).
const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'
const ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>'

export default {
	name: 'StatsMap',

	props: {
		// Häufungen bzw. eigene Orte mit Zählern (`places.list` der Statistik).
		spots: { type: Array, required: true },
		// Eigene Orte mit Radius (`places.named`).
		named: { type: Array, required: true },
		// Beschriftung eines Punkts: { title, detail }.
		describe: { type: Function, required: true },
	},

	watch: {
		spots() {
			this.draw()
		},
		named() {
			this.draw()
		},
	},

	mounted() {
		this.map = L.map(this.$refs.map, { scrollWheelZoom: false })
		L.tileLayer(TILE_URL, {
			maxZoom: 19,
			attribution: ATTRIBUTION,
			referrerPolicy: 'strict-origin-when-cross-origin',
		}).addTo(this.map)
		this.layer = L.layerGroup().addTo(this.map)
		// Zoomen mit dem Mausrad erst nach einem Klick, sonst bleibt die Seite beim Scrollen hängen.
		this.map.on('focus', () => this.map.scrollWheelZoom.enable())
		this.map.on('blur', () => this.map.scrollWheelZoom.disable())
		this.draw()
	},

	beforeUnmount() {
		this.map.remove()
	},

	methods: {
		draw() {
			this.layer.clearLayers()
			const bounds = L.latLngBounds([])
			for (const place of this.named) {
				const circle = L.circle([place.lat, place.lon], { radius: place.radius, className: 'stats-map__named' }).addTo(this.layer)
				circle.bindTooltip(this.text(place.name))
				// Den ganzen Umkreis in den Ausschnitt nehmen, nicht nur den Mittelpunkt.
				bounds.extend(L.latLng(place.lat, place.lon).toBounds(2 * place.radius))
			}
			const total = spot => spot.save + spot.read + spot.archive
			const most = Math.max(1, ...this.spots.map(total))
			for (const spot of this.spots) {
				// Fläche wächst mit der Anzahl.
				const marker = L.circleMarker([spot.lat, spot.lon], {
					radius: 6 + 12 * Math.sqrt(total(spot) / most),
					className: 'stats-map__spot',
				}).addTo(this.layer)
				const { title, detail } = this.describe(spot)
				const popup = document.createElement('div')
				popup.append(this.text(title, 'strong'), this.text(detail, 'div'))
				marker.bindPopup(popup)
				bounds.extend([spot.lat, spot.lon])
			}
			if (bounds.isValid()) {
				this.map.fitBounds(bounds, { padding: [32, 32], maxZoom: 16 })
			}
		},

		// Ortsnamen und Seiten stammen vom Nutzer bzw. aus dem Netz: nie als HTML einsetzen.
		text(value, tag = 'span') {
			const element = document.createElement(tag)
			element.textContent = value
			return element
		},
	},
}
</script>

<style lang="scss">
.stats-map {
	height: 360px;
	border-radius: var(--border-radius-large, 12px);
	margin-block-end: 12px;
	// Die Leaflet-Ebenen (z-index bis 1000) sollen nicht über Menüs und Dialogen liegen.
	isolation: isolate;

	&__spot { stroke: var(--stats-1, #257de0); fill: var(--stats-1, #257de0); fill-opacity: 0.5; }
	&__named { stroke: var(--stats-2, #f47230); fill: var(--stats-2, #f47230); fill-opacity: 0.12; }
}
</style>
