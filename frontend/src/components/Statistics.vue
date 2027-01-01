<template>
	<div class="stats">
		<header class="stats__head">
			<h2 class="stats__title">{{ t('merlin', 'Statistics') }}</h2>
			<div class="stats__segmented" role="radiogroup" :aria-label="t('merlin', 'Time range')">
				<button v-for="option in ranges"
					:key="option.value"
					type="button"
					role="radio"
					:aria-checked="range === option.value"
					:class="['stats__segment', { 'is-active': range === option.value }]"
					@click="range = option.value">
					{{ option.label }}
				</button>
			</div>
		</header>

		<NcLoadingIcon v-if="loading && !data" :size="32" />
		<p v-else-if="error" class="stats__hint">{{ t('merlin', 'Could not load the statistics') }}</p>
		<template v-else-if="data">
			<div v-if="!data.enabled" class="stats__notice">
				{{ t('merlin', 'Recording is switched off. New activity is not counted.') }}
				<NcButton variant="secondary" @click="setEnabled(true)">{{ t('merlin', 'Switch on') }}</NcButton>
			</div>

			<ul class="stats__tiles">
				<li v-for="tile in tiles" :key="tile.label" class="stats__tile">
					<span class="stats__value">{{ tile.value }}</span>
					<span class="stats__label">{{ tile.label }}</span>
				</li>
			</ul>

			<section v-if="points.length" class="stats__card">
				<h3>{{ t('merlin', 'Over time') }}</h3>
				<ul class="stats__legend">
					<li v-for="series in series" :key="series.key">
						<span class="stats__dot" :style="{ background: `var(${series.color})` }" />{{ series.label }}
					</li>
				</ul>
				<div class="stats__scroll">
					<svg :viewBox="`0 0 ${chartWidth} 150`" :style="{ minWidth: `${chartWidth}px` }" role="img" :aria-label="t('merlin', 'Over time')">
						<line x1="0" y1="130" :x2="chartWidth" y2="130" class="stats__axis" />
						<g v-for="(point, i) in points" :key="point.date">
							<rect v-for="(series, s) in series"
								:key="series.key"
								:x="i * groupWidth + 2 + s * (barWidth + 2)"
								:y="130 - barHeight(point[series.key])"
								:width="barWidth"
								:height="barHeight(point[series.key])"
								rx="2"
								:style="{ fill: `var(${series.color})` }">
								<title>{{ formatBucket(point.date) }} · {{ series.label }}: {{ point[series.key] }}</title>
							</rect>
							<text v-if="i % labelStep === 0" :x="i * groupWidth + 2" y="145" class="stats__tick">{{ formatBucket(point.date, true) }}</text>
						</g>
						<text x="0" y="10" class="stats__tick">{{ maxBar }}</text>
					</svg>
				</div>
				<h4>{{ t('merlin', 'Unarchived articles') }}</h4>
				<div class="stats__scroll">
					<svg :viewBox="`0 0 ${chartWidth} 90`" :style="{ minWidth: `${chartWidth}px` }" role="img" :aria-label="t('merlin', 'Unarchived articles')">
						<line x1="0" y1="80" :x2="chartWidth" y2="80" class="stats__axis" />
						<polyline :points="pileLine" class="stats__line" />
						<circle v-for="(point, i) in points"
							:key="point.date"
							:cx="i * groupWidth + groupWidth / 2"
							:cy="80 - (point.open / maxOpen) * 65"
							r="4"
							class="stats__marker">
							<title>{{ formatBucket(point.date) }}: {{ point.open }}</title>
						</circle>
						<text x="0" y="10" class="stats__tick">{{ maxOpen }}</text>
					</svg>
				</div>
			</section>

			<section class="stats__card">
				<h3>{{ t('merlin', 'Websites') }}</h3>
				<p v-if="!data.sites.length" class="stats__hint">{{ t('merlin', 'Nothing recorded in this period') }}</p>
				<div v-else class="stats__scroll">
					<table class="stats__table">
						<thead>
							<tr>
								<th v-for="column in siteColumns" :key="column.key" scope="col">
									<button type="button" :class="{ 'is-active': sort === column.key }" @click="sort = column.key">{{ column.label }}</button>
								</th>
							</tr>
						</thead>
						<tbody>
							<tr v-for="site in sortedSites" :key="site.domain">
								<th scope="row">{{ site.domain }}</th>
								<td>{{ site.saved }}</td>
								<td>{{ site.opened }}</td>
								<td>{{ site.finished }}</td>
								<td>{{ site.unread }}</td>
								<td>{{ duration(site.seconds) }}</td>
								<td>{{ site.paywalled }}</td>
								<td>{{ site.favorites }}</td>
								<td>{{ site.highlights + site.comments }}</td>
							</tr>
						</tbody>
					</table>
				</div>
			</section>

			<section class="stats__card">
				<h3>{{ t('merlin', 'When') }}</h3>
				<div class="stats__segmented" role="radiogroup" :aria-label="t('merlin', 'When')">
					<button v-for="option in actions"
						:key="option.value"
						type="button"
						role="radio"
						:aria-checked="action === option.value"
						:class="['stats__segment', { 'is-active': action === option.value }]"
						@click="action = option.value">
						{{ option.label }}
					</button>
				</div>
				<div class="stats__scroll">
					<div class="stats__heatmap">
						<span />
						<span v-for="hour in 24" :key="hour" class="stats__tick-cell">{{ (hour - 1) % 6 === 0 ? hour - 1 : '' }}</span>
						<template v-for="(row, day) in data.heatmap[action]" :key="day">
							<span class="stats__day">{{ weekday(day) }}</span>
							<span v-for="(count, hour) in row"
								:key="hour"
								class="stats__cell"
								:style="{ '--level': count / heatMax }"
								:title="`${weekday(day)} ${hour}:00 · ${count}`" />
						</template>
					</div>
				</div>
			</section>

			<section class="stats__card">
				<h3>{{ t('merlin', 'Waiting times and drop-off') }}</h3>
				<ul class="stats__tiles">
					<li v-for="tile in lagTiles" :key="tile.label" class="stats__tile">
						<span class="stats__value">{{ tile.value }}</span>
						<span class="stats__label">{{ tile.label }}</span>
					</li>
				</ul>
				<h4>{{ t('merlin', 'Average reading progress by length') }}</h4>
				<ul class="stats__bars">
					<li v-for="bucket in data.dropoff" :key="bucket.length">
						<span class="stats__bar-name">{{ lengthLabel(bucket.length) }}</span>
						<span class="stats__bar-track"><span class="stats__bar" :style="{ width: `${bucket.progress * 100}%` }" /></span>
						<span class="stats__bar-value">{{ bucket.count ? `${Math.round(bucket.progress * 100)} %` : '–' }}</span>
					</li>
				</ul>
			</section>

			<div class="stats__grid">
				<section v-for="list in lists" :key="list.title" class="stats__card">
					<h3>{{ list.title }}</h3>
					<p v-if="!list.items.length" class="stats__hint">{{ t('merlin', 'Nothing recorded in this period') }}</p>
					<ul v-else class="stats__bars">
						<li v-for="item in list.items" :key="item.name">
							<span class="stats__bar-name" :title="item.name">{{ item.label }}</span>
							<span class="stats__bar-track"><span class="stats__bar" :style="{ width: `${item.count / list.items[0].count * 100}%` }" /></span>
							<span class="stats__bar-value">{{ item.count }}</span>
						</li>
					</ul>
				</section>
			</div>

			<section class="stats__card">
				<h3>{{ t('merlin', 'Places') }}</h3>
				<p v-if="!data.places.hasLocations" class="stats__hint">
					{{ t('merlin', 'No places recorded in this period. Places are recorded only on devices where you switch them on.') }}
				</p>
				<StatsMap v-if="data.places.hasLocations || data.places.named.length"
					:spots="data.places.list"
					:named="data.places.named"
					:describe="describePlace" />
				<ul v-if="data.places.hasLocations" class="stats__places">
					<li v-for="(place, i) in data.places.list" :key="i">
						<div class="stats__place-head">
							<strong>{{ place.name || coordinates(place) }}</strong>
							<a :href="mapLink(place)" target="_blank" rel="noopener noreferrer">{{ t('merlin', 'Show on OpenStreetMap') }}</a>
							<NcButton v-if="!place.placeId" variant="tertiary" @click="editPlace(place)">{{ t('merlin', 'Name this place') }}</NcButton>
						</div>
						<div class="stats__hint">
							{{ t('merlin', 'Saved: {saved} · Read: {read} · Archived: {archived}', { saved: place.save, read: place.read, archived: place.archive }) }}
							<template v-if="place.seconds"> · {{ duration(place.seconds) }}</template>
							<template v-if="place.sites.length"> · {{ place.sites.map(s => s.name).join(', ') }}</template>
						</div>
					</li>
				</ul>

				<template v-if="data.places.named.length">
					<h4>{{ t('merlin', 'Your places') }}</h4>
					<ul class="stats__places">
						<li v-for="place in data.places.named" :key="place.id" class="stats__place-head">
							<strong>{{ place.name }}</strong>
							<span class="stats__hint">{{ coordinates(place) }} · {{ place.radius }} m</span>
							<NcButton variant="tertiary" @click="editPlace(place, place.id)">{{ t('merlin', 'Edit') }}</NcButton>
							<NcButton variant="tertiary" @click="removePlace(place.id)">{{ t('merlin', 'Delete') }}</NcButton>
						</li>
					</ul>
				</template>

				<form v-if="draft" class="stats__form" @submit.prevent="savePlace">
					<label>{{ t('merlin', 'Name') }}<input ref="placeName" v-model.trim="draft.name" type="text" maxlength="64" required></label>
					<label>{{ t('merlin', 'Radius in metres') }}<input v-model.number="draft.radius" type="number" min="20" max="50000" required></label>
					<NcButton variant="primary" type="submit">{{ t('merlin', 'Save') }}</NcButton>
					<NcButton variant="tertiary" @click="draft = null">{{ t('merlin', 'Cancel') }}</NcButton>
				</form>
			</section>

			<section class="stats__card">
				<h3>{{ t('merlin', 'Recording and privacy') }}</h3>
				<p class="stats__hint">{{ t('merlin', 'Statistics are stored only on your server and are visible only to you. They remain when an article is deleted, without its title and address.') }}</p>
				<label class="stats__check">
					<input type="checkbox" :checked="data.enabled" @change="setEnabled($event.target.checked)">
					{{ t('merlin', 'Record statistics') }}
				</label>
				<label class="stats__check">
					<input type="checkbox" :checked="location" @change="setLocation($event.target.checked)">
					{{ t('merlin', 'Record places in this browser, as precisely as possible') }}
				</label>
				<p v-if="locationDenied" class="stats__hint">{{ t('merlin', 'The browser did not allow access to the location.') }}</p>
				<div class="stats__actions">
					<NcButton variant="tertiary" @click="remove('locations')">{{ t('merlin', 'Delete all places') }}</NcButton>
					<NcButton variant="secondary" @click="remove('all')">{{ t('merlin', 'Delete statistics') }}</NcButton>
				</div>
			</section>
		</template>
	</div>
</template>

<script>
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import StatsMap from './StatsMap.vue'
import { createPlace, deletePlace, deleteStats, getStats, updatePlace } from '../api/stats.js'
import { showError } from '../platform/index.js'
import { currentLocation, locationEnabled, setLocationEnabled } from '../stats-tracker.js'

const DAY = 86400

export default {
	name: 'Statistics',

	components: { NcButton, NcLoadingIcon, StatsMap },

	data() {
		return {
			data: null,
			loading: true,
			error: false,
			range: '30',
			action: 'read',
			sort: 'saved',
			draft: null,
			location: locationEnabled(),
			locationDenied: false,
		}
	},

	computed: {
		ranges() {
			return [
				{ value: '30', label: this.t('merlin', '30 days') },
				{ value: '365', label: this.t('merlin', '12 months') },
				{ value: 'all', label: this.t('merlin', 'All time') },
			]
		},
		series() {
			return [
				{ key: 'saved', label: this.t('merlin', 'Saved articles'), color: '--stats-1' },
				{ key: 'opened', label: this.t('merlin', 'Opened'), color: '--stats-2' },
				{ key: 'archived', label: this.t('merlin', 'Archived'), color: '--stats-3' },
			]
		},
		actions() {
			return [
				{ value: 'save', label: this.t('merlin', 'Saved articles') },
				{ value: 'read', label: this.t('merlin', 'Opened') },
				{ value: 'archive', label: this.t('merlin', 'Archived') },
			]
		},
		tiles() {
			const { totals, pile } = this.data
			return [
				{ label: this.t('merlin', 'Saved articles'), value: totals.saved },
				{ label: this.t('merlin', 'Opened'), value: totals.opened },
				{ label: this.t('merlin', 'Read to the end'), value: totals.finished },
				{ label: this.t('merlin', 'Archived'), value: totals.archived },
				{ label: this.t('merlin', 'Measured reading time'), value: this.duration(totals.readSeconds) },
				{ label: this.t('merlin', 'Unarchived now'), value: pile.open },
				{ label: this.t('merlin', 'Reading time left'), value: this.duration(pile.openMinutes * 60) },
				{ label: this.t('merlin', 'Oldest unarchived, in days'), value: pile.oldestDays },
			]
		},
		lagTiles() {
			const { lag } = this.data
			const days = value => value === null ? '–' : value.toLocaleString()
			return [
				{ label: this.t('merlin', 'Days from saving to reading (median)'), value: days(lag.saveToReadDays) },
				{ label: this.t('merlin', 'Days from saving to archiving (median)'), value: days(lag.saveToArchiveDays) },
				{ label: this.t('merlin', 'Age in days when saved (median)'), value: days(lag.publishToSaveDays) },
			]
		},
		points() {
			return this.data?.totals.saved || this.data?.totals.opened || this.data?.totals.archived
				? this.data.timeline.points
				: []
		},
		groupWidth() {
			return Math.max(20, Math.floor(640 / Math.max(1, this.points.length)))
		},
		barWidth() {
			return Math.min(16, Math.max(3, Math.floor((this.groupWidth - 4) / 3) - 2))
		},
		chartWidth() {
			return Math.max(640, this.points.length * this.groupWidth)
		},
		labelStep() {
			return Math.max(1, Math.ceil(56 / this.groupWidth))
		},
		maxBar() {
			return Math.max(1, ...this.points.flatMap(p => [p.saved, p.opened, p.archived]))
		},
		maxOpen() {
			return Math.max(1, ...this.points.map(p => p.open))
		},
		pileLine() {
			return this.points
				.map((p, i) => `${i * this.groupWidth + this.groupWidth / 2},${80 - (p.open / this.maxOpen) * 65}`)
				.join(' ')
		},
		siteColumns() {
			return [
				{ key: 'domain', label: this.t('merlin', 'Website') },
				{ key: 'saved', label: this.t('merlin', 'Saved articles') },
				{ key: 'opened', label: this.t('merlin', 'Opened') },
				{ key: 'finished', label: this.t('merlin', 'Read to the end') },
				{ key: 'unread', label: this.t('merlin', 'Never read') },
				{ key: 'seconds', label: this.t('merlin', 'Reading time') },
				{ key: 'paywalled', label: this.t('merlin', 'Behind paywall') },
				{ key: 'favorites', label: this.t('merlin', 'Favorites') },
				{ key: 'highlights', label: this.t('merlin', 'Highlights and comments') },
			]
		},
		sortedSites() {
			const key = this.sort
			const value = site => key === 'highlights' ? site.highlights + site.comments : site[key]
			return [...this.data.sites].sort((a, b) => key === 'domain'
				? a.domain.localeCompare(b.domain)
				: value(b) - value(a))
		},
		heatMax() {
			return Math.max(1, ...this.data.heatmap[this.action].flat())
		},
		lists() {
			const media = {
				text: this.t('merlin', 'Text'),
				video: this.t('merlin', 'Video'),
				audio: this.t('merlin', 'Audio'),
				pdf: 'PDF',
				image: this.t('merlin', 'Images'),
				file: this.t('merlin', 'Other files'),
			}
			const clients = { ios: 'iOS', android: 'Android', web: 'Web', firefox: 'Firefox', chromium: 'Chrome', thunderbird: 'Thunderbird' }
			const named = (items, names = {}) => items.map(item => ({ ...item, label: names[item.name] ?? item.name }))
			return [
				{ title: this.t('merlin', 'Tags'), items: named(this.data.tags) },
				{ title: this.t('merlin', 'Authors'), items: named(this.data.authors) },
				{ title: this.t('merlin', 'Media type'), items: named(this.data.media, media) },
				{ title: this.t('merlin', 'Saved with'), items: named(this.data.clients, clients) },
			]
		},
	},

	watch: {
		range() {
			this.load()
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		async load() {
			const range = this.range
			this.loading = true
			try {
				const from = range === 'all' ? null : Math.floor(Date.now() / 1000) - Number(range) * DAY
				const data = await getStats({ from })
				if (range === this.range) {
					this.data = data
					this.error = false
				}
			} catch (error) {
				console.error('Failed to load statistics:', error)
				this.error = true
			} finally {
				this.loading = false
			}
		},

		barHeight(count) {
			return count ? Math.max(2, (count / this.maxBar) * 115) : 0
		},

		formatBucket(date, short = false) {
			const [year, month, day] = date.split('-').map(Number)
			const value = new Date(year, month - 1, day || 1)
			if (day) return value.toLocaleDateString(undefined, { day: 'numeric', month: 'short' })
			return value.toLocaleDateString(undefined, short ? { month: 'short', year: '2-digit' } : { month: 'long', year: 'numeric' })
		},

		/** 0 = Montag */
		weekday(day) {
			return new Date(2024, 0, 1 + day).toLocaleDateString(undefined, { weekday: 'short' })
		},

		duration(seconds) {
			const minutes = Math.round(seconds / 60)
			return minutes < 60
				? this.t('merlin', '{minutes} min', { minutes })
				: this.t('merlin', '{hours} h {minutes} min', { hours: Math.floor(minutes / 60), minutes: minutes % 60 })
		},

		lengthLabel(length) {
			return {
				short: this.t('merlin', 'Up to 3 min'),
				medium: this.t('merlin', '4 to 7 min'),
				long: this.t('merlin', '8 to 15 min'),
				'very-long': this.t('merlin', 'Over 15 min'),
			}[length]
		},

		coordinates(place) {
			return `${place.lat.toFixed(5)}, ${place.lon.toFixed(5)}`
		},

		mapLink(place) {
			return `https://www.openstreetmap.org/?mlat=${place.lat}&mlon=${place.lon}#map=17/${place.lat}/${place.lon}`
		},

		describePlace(place) {
			const counts = this.t('merlin', 'Saved: {saved} · Read: {read} · Archived: {archived}', { saved: place.save, read: place.read, archived: place.archive })
			const sites = place.sites.map(s => s.name).join(', ')
			return { title: place.name || this.coordinates(place), detail: sites ? `${counts} · ${sites}` : counts }
		},

		editPlace(place, id = null) {
			this.draft = { id, name: place.name || '', lat: place.lat, lon: place.lon, radius: place.radius || 150 }
			this.$nextTick(() => this.$refs.placeName?.focus())
		},

		async change(action) {
			try {
				await action()
				await this.load()
			} catch (error) {
				console.error('Statistics change failed:', error)
				showError(this.t('merlin', 'That did not work'))
			}
		},

		savePlace() {
			const { id, ...place } = this.draft
			return this.change(async () => {
				await (id ? updatePlace(id, place) : createPlace(place))
				this.draft = null
			})
		},

		removePlace(id) {
			return this.change(() => deletePlace(id))
		},

		remove(what) {
			const question = what === 'all'
				? this.t('merlin', 'Delete all statistics and places? This cannot be undone.')
				: this.t('merlin', 'Delete all recorded places? This cannot be undone.')
			if (!window.confirm(question)) return
			return this.change(() => deleteStats(what))
		},

		setEnabled(enabled) {
			return this.change(() => this.$store.dispatch('updateSettings', { ...this.$store.state.settings, statsEnabled: enabled }))
		},

		async setLocation(enabled) {
			setLocationEnabled(enabled)
			this.location = enabled
			this.locationDenied = false
			// Fragt sofort nach der Berechtigung, nicht erst beim nächsten Artikel.
			if (enabled && !(await currentLocation())) {
				setLocationEnabled(false)
				this.location = false
				this.locationDenied = true
			}
		},
	},
}
</script>

<style scoped lang="scss">
.stats {
	--stats-1: #257de0;
	--stats-2: #f47230;
	--stats-3: #00b894;

	max-width: 960px;
	margin: 0 auto;
	padding: 20px 16px 120px;
	width: 100%;
	box-sizing: border-box;

	:where(ul) { list-style: none; margin: 0; padding: 0; }

	&__head {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		justify-content: space-between;
		gap: 12px;
		padding-inline-start: 32px;
	}
	&__title { margin: 0; }

	&__segmented {
		display: inline-flex;
		flex-wrap: wrap;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		overflow: hidden;
	}
	&__segment {
		border: 0;
		border-radius: 0;
		margin: 0;
		background: transparent;
		&.is-active {
			background: var(--color-primary-element);
			color: var(--color-primary-element-text);
		}
	}

	&__card {
		margin-top: 20px;
		padding: 16px;
		border: 1px solid var(--color-border);
		border-radius: var(--border-radius-large);
		min-width: 0;
		h3 { margin: 0 0 12px; }
		h4 { margin: 16px 0 8px; }
	}
	&__grid {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
		column-gap: 20px;
	}
	&__hint { color: var(--color-text-maxcontrast); }
	&__notice {
		display: flex;
		flex-wrap: wrap;
		align-items: center;
		gap: 12px;
		margin-top: 16px;
		padding: 12px 16px;
		background: var(--color-background-dark);
		border-radius: var(--border-radius-large);
	}

	&__tiles {
		display: grid;
		grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
		gap: 12px;
		margin-top: 16px;
	}
	&__tile {
		display: flex;
		flex-direction: column;
		padding: 12px;
		background: var(--color-background-hover);
		border-radius: var(--border-radius-large);
	}
	&__value { font-size: 24px; font-weight: 600; line-height: 1.3; }
	&__label { color: var(--color-text-maxcontrast); }

	&__scroll { overflow-x: auto; }
	svg { display: block; width: 100%; }
	&__axis { stroke: var(--color-border-dark, var(--color-border)); stroke-width: 1; }
	&__line { fill: none; stroke: var(--stats-1); stroke-width: 2; stroke-linejoin: round; }
	&__marker { fill: var(--stats-1); stroke: var(--color-main-background); stroke-width: 2; }
	&__tick { fill: var(--color-text-maxcontrast); font-size: 11px; }
	&__legend { display: flex; flex-wrap: wrap; gap: 16px; margin-bottom: 8px; }
	&__dot { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-inline-end: 6px; }

	&__table {
		width: 100%;
		border-collapse: collapse;
		th, td { padding: 6px 8px; border-bottom: 1px solid var(--color-border); text-align: end; white-space: nowrap; }
		th:first-child { text-align: start; }
		td { font-variant-numeric: tabular-nums; }
		thead button {
			border: 0;
			background: transparent;
			padding: 0;
			margin: 0;
			min-height: 0;
			color: var(--color-text-maxcontrast);
			&.is-active { color: var(--color-main-text); font-weight: 600; }
		}
	}

	&__heatmap {
		display: grid;
		grid-template-columns: 3em repeat(24, minmax(12px, 1fr));
		gap: 2px;
		margin-top: 12px;
		min-width: 400px;
	}
	&__day, &__tick-cell { font-size: 11px; color: var(--color-text-maxcontrast); }
	&__cell {
		aspect-ratio: 1;
		border-radius: 3px;
		background: var(--color-background-dark);
		background: color-mix(in srgb, var(--stats-1) calc(var(--level) * 100%), var(--color-background-dark));
	}

	&__bars li {
		display: grid;
		grid-template-columns: minmax(80px, 40%) 1fr 4em;
		align-items: center;
		gap: 8px;
		padding: 3px 0;
	}
	&__bar-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
	&__bar-track { display: block; height: 8px; }
	&__bar { display: block; height: 100%; border-radius: 0 4px 4px 0; background: var(--stats-1); }
	&__bar-value { text-align: end; font-variant-numeric: tabular-nums; }

	&__places li { padding: 8px 0; border-bottom: 1px solid var(--color-border); }
	&__place-head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
	&__place-head a { text-decoration: underline; }
	&__form {
		display: flex;
		flex-wrap: wrap;
		align-items: flex-end;
		gap: 12px;
		margin-top: 12px;
		label { display: flex; flex-direction: column; }
	}
	&__check { display: flex; align-items: center; gap: 8px; padding: 4px 0; input { min-height: 0; } }
	&__actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
}
</style>

<style lang="scss">
body[data-theme-dark] .stats,
body[data-themes*='dark'] .stats {
	--stats-1: #338ced;
	--stats-2: #e76624;
	--stats-3: #00a888;
}
</style>
