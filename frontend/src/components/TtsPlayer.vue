<template>
	<div v-if="state.status" class="tts-player" :class="{ 'tts-player--reader': inReader }" :style="playerStyle"
		role="region" :aria-label="t('merlin', 'Read aloud')">
		<span v-if="state.status === 'error'" class="tts-message" role="alert">
			{{ t('merlin', 'Reading aloud is not available right now') }}
		</span>
		<template v-else>
			<span v-if="state.status === 'loading'" class="tts-spinner" aria-hidden="true" />
			<button v-else type="button" class="tts-button"
				:title="state.status === 'playing' ? t('merlin', 'Pause') : t('merlin', 'Resume')"
				:aria-label="state.status === 'playing' ? t('merlin', 'Pause') : t('merlin', 'Resume')"
				@click="toggle">
				<Pause v-if="state.status === 'playing'" :size="22" />
				<Play v-else :size="22" />
			</button>

			<div class="tts-main">
				<button type="button" class="tts-title" @click="$emit('open-article', state.article)">
					{{ state.status === 'loading' ? t('merlin', 'Preparing audio …') : state.article.title }}
				</button>
				<div class="tts-progress">
					<span>{{ format(state.elapsed) }}</span>
					<span class="tts-track"><span class="tts-fill" :style="{ width: percent + '%' }" /></span>
					<span>{{ state.duration > 0 ? format(state.duration) : '–:––' }}</span>
				</div>
			</div>
		</template>

		<button type="button" class="tts-button" :title="t('merlin', 'Stop reading aloud')"
			:aria-label="t('merlin', 'Stop reading aloud')" @click="stop">
			<Close :size="20" />
		</button>
	</div>
</template>

<script>
import Play from 'vue-material-design-icons/Play.vue'
import Pause from 'vue-material-design-icons/Pause.vue'
import Close from 'vue-material-design-icons/Close.vue'
import { ttsState, toggleReading, stopReading } from '../tts-player.js'

export default {
	name: 'TtsPlayer',

	components: { Play, Pause, Close },

	props: {
		/** Im Reader rückt der Player über das Dock bzw. die untere Leiste. */
		inReader: { type: Boolean, default: false },
		accent: { type: String, default: '#FF3B30' },
	},

	emits: ['open-article'],

	data() {
		return { state: ttsState, center: null }
	},

	computed: {
		percent() {
			return this.state.duration > 0 ? Math.min(100, this.state.elapsed / this.state.duration * 100) : 0
		},

		// Akzentfarbe wie das Reader-Dock, Schrift je nach Helligkeit.
		playerStyle() {
			const hex = String(this.accent).replace('#', '')
			const full = hex.length === 3 ? hex.split('').map(c => c + c).join('') : hex
			const valid = /^[0-9a-f]{6}$/i.test(full)
			const [r, g, b] = valid ? [0, 2, 4].map(i => parseInt(full.substring(i, i + 2), 16)) : [255, 59, 48]
			const luma = (r * 299 + g * 587 + b * 114) / 1000
			return {
				background: this.accent,
				color: luma > 170 ? '#1d1d1f' : '#fff',
				left: this.center === null ? null : this.center + 'px',
			}
		},
	},

	// Mittig über dem Inhalt (neben der Seitenleiste), aber fest am Fenster:
	// .app-content scrollt in der Listenansicht selbst.
	mounted() {
		const content = this.$el.parentElement?.closest('.app-content')
		if (!content || !window.ResizeObserver) return
		this._observer = new ResizeObserver(() => {
			const rect = content.getBoundingClientRect()
			this.center = rect.left + rect.width / 2
		})
		this._observer.observe(content)
	},

	beforeUnmount() {
		this._observer?.disconnect()
	},

	methods: {
		toggle: toggleReading,
		stop: stopReading,

		format(seconds) {
			const total = Math.max(0, Math.floor(seconds))
			return `${Math.floor(total / 60)}:${String(total % 60).padStart(2, '0')}`
		},
	},
}
</script>

<style scoped>
.tts-player {
	position: fixed;
	left: 50%;
	bottom: 24px;
	transform: translateX(-50%);
	z-index: 101;
	display: flex;
	align-items: center;
	gap: 8px;
	width: min(440px, calc(100% - 32px));
	min-height: 52px;
	padding: 4px 8px;
	border-radius: 999px;
	box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
}

/* Über dem Dock (24px Abstand + Höhe) */
.tts-player--reader {
	bottom: 92px;
}

@media (max-width: 768px) {
	.tts-player {
		bottom: calc(16px + env(safe-area-inset-bottom, 0px));
	}

	.tts-player--reader {
		bottom: calc(64px + env(safe-area-inset-bottom, 0px));
	}
}

/* Nextcloud gibt <button> eigene Farben, Rahmen und Mindesthöhen. */
.tts-button,
.tts-title {
	margin: 0 !important;
	border: 0 !important;
	background: transparent !important;
	color: inherit !important;
	cursor: pointer;
}

.tts-button {
	display: flex;
	flex: none;
	align-items: center;
	justify-content: center;
	width: 40px;
	height: 40px;
	padding: 0 !important;
	border-radius: 50% !important;
}

.tts-button:hover {
	background: rgba(127, 127, 127, 0.25) !important;
}

.tts-main {
	flex: 1;
	min-width: 0;
}

.tts-title {
	display: block;
	width: 100%;
	min-height: 0 !important;
	height: auto !important;
	padding: 0 !important;
	overflow: hidden;
	font-size: 13px;
	line-height: 1.6;
	text-align: start;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.tts-progress {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 11px;
	font-variant-numeric: tabular-nums;
}

.tts-track {
	position: relative;
	flex: 1;
	height: 4px;
	overflow: hidden;
	border-radius: 2px;
}

.tts-track::before {
	content: '';
	position: absolute;
	inset: 0;
	background: currentColor;
	opacity: 0.35;
}

.tts-fill {
	position: absolute;
	inset-block: 0;
	inset-inline-start: 0;
	background: currentColor;
}

.tts-message {
	flex: 1;
	padding-inline-start: 16px;
	font-size: 13px;
}

.tts-spinner {
	flex: none;
	width: 20px;
	height: 20px;
	margin: 10px;
	border: 2px solid currentColor;
	border-top-color: transparent;
	border-radius: 50%;
	animation: tts-spin 0.8s linear infinite;
}

@keyframes tts-spin {
	to { transform: rotate(360deg); }
}
</style>
