<template>
	<div class="article-list">
		<div class="article-search">
			<label class="article-search-field">
				<Magnify :size="16" class="article-search-icon" />
				<input
					v-model="searchQuery"
					type="text"
					:placeholder="t('merlin', 'Search articles…')"
					class="article-search-input"
					@keydown.escape="searchQuery = ''">
				<button
					v-if="searchQuery"
					type="button"
					class="article-search-clear"
					:aria-label="t('merlin', 'Clear search')"
					@click="searchQuery = ''">
					<Close :size="14" />
				</button>
			</label>
		</div>

		<NcEmptyContent
			v-if="!loading && articles.length === 0"
			:name="emptyTitle"
			:description="emptyDescription">
			<template #icon>
				<Magnify v-if="searchQuery.trim()" :size="64" />
				<PlayCircleOutline v-else-if="filterCategory && filterCategory.startsWith('videos-')" :size="64" />
				<Headphones v-else-if="filterCategory && filterCategory.startsWith('audio-')" :size="64" />
				<FolderOutline v-else-if="filterCategory && filterCategory.startsWith('files-')" :size="64" />
				<BookOpen v-else :size="64" />
			</template>
		</NcEmptyContent>

		<NcLoadingIcon v-else-if="loading" :size="64" />

		<!-- Neue Karten (Hintergrund-Aktualisierung, Hinzufügen) schieben sich
		     ein, die übrigen rücken nach. Beim Laden einer anderen Ansicht wird
		     das Raster neu aufgebaut und bewegt sich nicht. -->
		<TransitionGroup v-else tag="div" name="card" class="articles-grid">
			<ArticleCard
				v-for="article in articles"
				:key="article.id"
				:article="article"
				:show-archived-state="!isArchiveView"
				@click="$emit('open-article', article)"
				@open="$emit('open-article', article)"
				@archive="toggleArchive(article.id)"
				@favorite="toggleFavorite(article.id)"
				@delete="deleteArticle(article.id)" />
		</TransitionGroup>
	</div>
</template>

<script>
import { mapActions, mapMutations } from 'vuex'
import {
    NcEmptyContent,
    NcLoadingIcon
} from '@nextcloud/vue'
import BookOpen from 'vue-material-design-icons/BookOpen.vue'
import PlayCircleOutline from 'vue-material-design-icons/PlayCircleOutline.vue'
import Headphones from 'vue-material-design-icons/Headphones.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import Close from 'vue-material-design-icons/Close.vue'
import ArticleCard from './ArticleCard.vue'

export default {
	name: 'ArticleList',

	components: {
		NcEmptyContent,
		NcLoadingIcon,
		BookOpen,
		PlayCircleOutline,
		Headphones,
		FolderOutline,
		Magnify,
		Close,
		ArticleCard,
	},

	props: {
		articles: {
			type: Array,
			required: true,
		},
		loading: {
			type: Boolean,
			default: false,
		},
		filterCategory: {
			type: String,
			default: null,
		},
	},

	data() {
		return {
			searchQuery: '',
			_searchDebounceTimer: null,
		}
	},

	computed: {
		// Archiv-Ansicht ('pages-archived' usw.): dort keine Archiv-Plakette.
		isArchiveView() {
			return !!this.filterCategory && this.filterCategory.endsWith('-archived')
		},
		emptyTitle() {
			if (this.searchQuery.trim()) {
				return t('merlin', 'No results for "{query}"', { query: this.searchQuery.trim() })
			}
			if (this.filterCategory && this.filterCategory.startsWith('videos-')) {
				return t('merlin', 'No videos yet')
			}
			if (this.filterCategory && this.filterCategory.startsWith('audio-')) {
				return t('merlin', 'No audio yet')
			}
			if (this.filterCategory && this.filterCategory.startsWith('files-')) {
				return t('merlin', 'No files yet')
			}
			return t('merlin', 'No articles yet')
		},
		emptyDescription() {
			if (this.searchQuery.trim()) {
				return t('merlin', 'Try a different search term')
			}
			if (this.filterCategory && this.filterCategory.startsWith('videos-')) {
				return t('merlin', 'Save video links to watch them here')
			}
			if (this.filterCategory && this.filterCategory.startsWith('audio-')) {
				return t('merlin', 'Save podcast and radio links to listen to them here')
			}
			if (this.filterCategory && this.filterCategory.startsWith('files-')) {
				return t('merlin', 'Share images, PDFs and other files from your phone to Merlin to find them here')
			}
			return t('merlin', 'Add your first article to get started')
		},
	},

	watch: {
		// Debounced live search: `searchArticles` hits a dedicated backend
		// endpoint, so we avoid firing it on every keystroke.
		searchQuery(query) {
			clearTimeout(this._searchDebounceTimer)
			this._searchDebounceTimer = setTimeout(() => {
				const trimmed = query.trim()
				this.SET_FILTER({ key: 'search', value: trimmed })
				if (trimmed) {
					this.searchArticles(trimmed)
				} else {
					// Query cleared – restore the list for the active sidebar filter.
					this.fetchArticles()
				}
			}, 300)
		},
		// Switching sidebar filter/category while a search is active would
		// otherwise leave a stale query in the box that no longer matches
		// what's on screen (fetchArticles() in App.vue already replaced the
		// list using the new filter, bypassing the search box entirely).
		filterCategory() {
			this.searchQuery = ''
		},
	},

	beforeUnmount() {
		clearTimeout(this._searchDebounceTimer)
	},

	methods: {
		...mapActions(['deleteArticle', 'toggleArchive', 'toggleFavorite', 'searchArticles', 'fetchArticles']),
		...mapMutations(['SET_FILTER']),
	},
}
</script>

<style scoped>
.article-list {
	padding: 20px;
	/* Safe area für Landscape-Modus (Notch/Dynamic Island seitlich) */
	padding-left: max(20px, env(safe-area-inset-left, 20px));
	padding-right: max(20px, env(safe-area-inset-right, 20px));
	min-height: 100%;
}

.article-search {
	/* The NcAppNavigationToggle floats over the top-start corner of the
	   content area: 4px padding + 44px button, so its centre sits 26px from
	   the top. Pull the 36px search field up (list padding is 20px) so both
	   share that centre line, and leave room for the button at its side. */
	margin-top: -12px;
	margin-bottom: 16px;
	padding-inline-start: 48px;
}

.article-search-field {
	display: flex;
	align-items: center;
	gap: 8px;
	height: 36px;
	padding: 0 12px;
	border-radius: var(--border-radius-pill, 999px);
	background: var(--color-background-hover);
	border: 1px solid transparent;
	color: var(--color-text-maxcontrast);
	transition: color 120ms, border-color 120ms;
}

.article-search-field:focus-within {
	color: var(--color-main-text);
	border-color: var(--color-primary-element);
}

.article-search-icon {
	flex-shrink: 0;
}

.article-search-input {
	flex: 1;
	min-width: 0;
	border: none;
	outline: none;
	background: transparent;
	font-size: 14px;
	font-family: inherit;
	color: inherit;
	padding: 0;
}

.article-search-clear {
	border: none;
	background: transparent;
	color: var(--color-text-maxcontrast);
	cursor: pointer;
	padding: 0;
	display: inline-flex;
	align-items: center;
	justify-content: center;
}

.article-search-clear:hover {
	color: var(--color-main-text);
}

.articles-grid {
	display: grid;
	grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
	gap: 20px;
}

.articles-grid > .card-enter-active {
	transition: opacity 0.4s ease, transform 0.4s ease;
}

.articles-grid > .card-enter-from {
	opacity: 0;
	transform: translateY(-24px);
}

.articles-grid > .card-move {
	transition: transform 0.4s ease;
}

@media (max-width: 768px) {
	.article-list {
		padding: 12px;
		padding-left: max(12px, env(safe-area-inset-left, 12px));
		padding-right: max(12px, env(safe-area-inset-right, 12px));
	}

	.articles-grid {
		grid-template-columns: 1fr;
		gap: 12px;
	}
}
</style>
