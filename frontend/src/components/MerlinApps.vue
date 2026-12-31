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
						<OpenInNew :size="18" />
					</a>
				</li>
			</ul>
		</div>
	</div>
</template>

<script>
import { markRaw } from 'vue'
import Android from 'vue-material-design-icons/Android.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import PuzzleOutline from 'vue-material-design-icons/PuzzleOutline.vue'

export default {
	name: 'MerlinApps',

	components: { OpenInNew },

	data() {
		return {
			apps: [
				{ name: 'Firefox', icon: markRaw(PuzzleOutline), url: 'https://addons.mozilla.org/firefox/addon/merlin-leseliste/' },
				{ name: 'Edge', icon: markRaw(PuzzleOutline), url: 'https://microsoftedge.microsoft.com/addons/detail/merlin-leseliste/lmjhhgkmajnifnbjpoadmholldfafhjg' },
				{ name: 'Thunderbird', icon: markRaw(EmailOutline), url: 'https://addons.thunderbird.net/thunderbird/addon/merlin/' },
				{ name: 'Android', icon: markRaw(Android), url: 'https://github.com/Dexxes/merlin-android/releases/latest' },
			],
		}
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
.apps__list li { list-style: none; }
.apps__list li + li { border-top: 1px solid var(--color-border); }
.apps__link { display: flex; align-items: center; gap: 12px; padding: 16px 20px; }
.apps__link:hover, .apps__link:focus-visible { background: var(--color-background-hover); }
.apps__name { flex: 1; font-weight: 500; }
</style>
