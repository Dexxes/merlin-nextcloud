<!-- Die anderen Merlin-Plattformen; Eigennamen werden nicht übersetzt. -->
<template>
	<div class="apps-scroll">
		<div class="apps">
			<h2 class="apps__title">{{ t('merlin', 'Merlin apps and extensions') }}</h2>
			<ul class="apps__list">
				<li v-for="app in apps" :key="app.name">
					<a class="apps__link" :href="app.url" target="_blank" rel="noopener noreferrer">
						<component :is="app.icon" :size="20" />
						<span class="apps__name">{{ app.name }}</span>
					</a>
					<button type="button"
						class="apps__share"
						:title="t('merlin', 'Share')"
						:aria-label="t('merlin', 'Share') + ': ' + app.name"
						@click="share(app)">
						<ShareVariant :size="18" />
					</button>
				</li>
			</ul>
		</div>
	</div>
</template>

<script>
import { markRaw } from 'vue'
import { showError, showSuccess } from '../platform/index.js'
import Android from 'vue-material-design-icons/Android.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import ShareVariant from 'vue-material-design-icons/ShareVariant.vue'
import Web from 'vue-material-design-icons/Web.vue'

export default {
	name: 'MerlinApps',

	components: { ShareVariant },

	data() {
		return {
			apps: [
				{ name: 'Firefox', icon: markRaw(Web), url: 'https://addons.mozilla.org/firefox/addon/merlin-leseliste/' },
				{ name: 'Edge', icon: markRaw(Web), url: 'https://microsoftedge.microsoft.com/addons/detail/merlin-leseliste/lmjhhgkmajnifnbjpoadmholldfafhjg' },
				{ name: 'Thunderbird', icon: markRaw(EmailOutline), url: 'https://addons.thunderbird.net/thunderbird/addon/merlin/' },
				{ name: 'Android', icon: markRaw(Android), url: 'https://github.com/Dexxes/merlin-android/releases/latest' },
			],
		}
	},

	methods: {
		// Ohne Teilen-Dialog des Browsers landet der Link in der Zwischenablage.
		async share(app) {
			try {
				if (navigator.share) {
					await navigator.share({ title: app.name, url: app.url })
					return
				}
				await navigator.clipboard.writeText(app.url)
				showSuccess(this.t('merlin', 'Link copied to clipboard'))
			} catch (error) {
				if (error?.name !== 'AbortError') showError(this.t('merlin', 'Could not copy link'))
			}
		},
	},
}
</script>

<style scoped>
.apps-scroll {
	height: 100%;
	overflow-y: auto;
	padding: 32px 40px 48px;
	box-sizing: border-box;
}
.apps { max-width: 760px; margin: 0 auto; }
.apps__title { font-size: 28px; font-weight: 700; margin: 0 0 24px; letter-spacing: -0.2px; }
.apps__list {
	list-style: none;
	margin: 0;
	padding: 0;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	overflow: hidden;
}
.apps__list li { display: flex; align-items: center; list-style: none; }
.apps__list li + li { border-top: 1px solid var(--color-border); }
.apps__link { display: flex; flex: 1; align-items: center; gap: 12px; padding: 16px 20px; }
.apps__link:hover, .apps__link:focus-visible { background: var(--color-background-hover); }
.apps__name { flex: 1; font-weight: 500; }
.apps__share {
	display: flex;
	flex: none;
	margin: 0 12px 0 0;
	padding: 8px;
	background: transparent;
	border: 0;
	color: var(--color-main-text);
}
.apps__share:hover, .apps__share:focus-visible { background: var(--color-background-hover); }
</style>
