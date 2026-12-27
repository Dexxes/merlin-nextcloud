<template>
	<NcAppNavigation :class="['merlin-sidebar', themeClass]">
		<template #list>
			<!-- Add article -->
			<div class="sidebar-new-article">
				<NcButton
					variant="tertiary"
					wide
					class="new-article-btn"
					@click="$emit('add-article')">
					<template #icon>
						<Plus :size="20" />
					</template>
					{{ t('merlin', 'Add Article') }}
				</NcButton>
			</div>

			<!-- Media type tabs (Text/Video/Audio/Files) in the underline style of
			     TabBar; only the active one shows its name, all four names don't
			     fit beside their icons.
			     Below them the Unread(/Unwatched/Not listened)/Favorites/Archived
			     views of the selected type. Clicking a tab opens its first view
			     (Unread/Unwatched/Not listened/Not opened). "Mixed"
			     articles (text with embedded media) count as text; files saved
			     from the phone ("Merlin files") only show under Files. -->
			<li class="media-tabs-row">
				<div class="media-tabs" role="tablist" :aria-label="t('merlin', 'Media type')">
					<button
						v-for="tab in mediaTabs"
						:key="tab.group"
						type="button"
						role="tab"
						class="media-tab"
						:class="{ 'is-active': menuGroup === tab.group }"
						:aria-selected="menuGroup === tab.group ? 'true' : 'false'"
						:aria-label="tab.label"
						:title="tab.label"
						@click="selectTab(tab.group)">
						<component :is="tab.icon" :size="20" />
						<span v-if="menuGroup === tab.group" class="media-tab__label">{{ tab.label }}</span>
					</button>
				</div>
			</li>
			<NcAppNavigationItem
				v-for="item in groupFilters"
				:key="item.filter"
				class="view-filter"
				:name="item.label"
				:active="currentFilter === item.filter"
				@click="$emit('filter', item.filter)">
				<template #icon>
					<component :is="item.icon" :size="20" />
				</template>
				<template #counter>
					<NcCounterBubble :count="item.count" />
				</template>
			</NcAppNavigationItem>

			<template v-if="tags.length">
				<li class="sidebar-separator" aria-hidden="true" />
				<NcAppNavigationCaption :name="t('merlin', 'Tags')" />

				<!-- Tag search: only worth it once the list is long enough to collapse -->
				<li v-if="tags.length > collapsedRestLimit" class="tags-search-row">
					<NcTextField
						v-model="tagQuery"
						:label="t('merlin', 'Filter tags…')"
						:show-trailing-button="tagQuery !== ''"
						:trailing-button-label="t('merlin', 'Clear search')"
						@trailing-button-click="tagQuery = ''"
						@keydown.escape="tagQuery = ''">
						<template #icon>
							<Magnify :size="20" />
						</template>
					</NcTextField>
				</li>

				<!-- Tags: same rows as the views above (colored dot instead of an
				     icon, counter bubble), as a tree: sub-tags are indented below
				     their parent, which gets a chevron to fold them. While searching,
				     matches are listed flat with their path. Eye and trash sit inline
				     next to each tag, "Move to…" in the menu; hidden tags
				     (excludedTagIds, also editable in Settings) and their sub-tags
				     are dimmed. -->
				<NcAppNavigationItem
					v-for="row in visibleTags"
					:key="row.tag.id"
					:class="['tag-row', { 'is-hidden-tag': isTagDimmed(row.tag.id) }]"
					:style="{ '--tag-depth': row.depth }"
					:name="row.label"
					:active="currentTagId === row.tag.id"
					:inline-actions="2"
					@click="$emit('filter-tag', row.tag.id)">
					<template #icon>
						<span class="tag-icon">
							<span v-if="row.hasChildren"
								class="tag-fold tag-fold--toggle"
								role="button"
								tabindex="0"
								:aria-expanded="isExpanded(row.tag.id) ? 'true' : 'false'"
								:aria-label="isExpanded(row.tag.id) ? t('merlin', 'Collapse sub-tags') : t('merlin', 'Expand sub-tags')"
								:title="isExpanded(row.tag.id) ? t('merlin', 'Collapse sub-tags') : t('merlin', 'Expand sub-tags')"
								@click.stop.prevent="toggleExpanded(row.tag.id)"
								@keydown.enter.space.stop.prevent="toggleExpanded(row.tag.id)">
								<ChevronDown v-if="isExpanded(row.tag.id)" :size="14" />
								<ChevronRight v-else :size="14" />
							</span>
							<span v-else class="tag-fold" />
							<span class="tag-dot" :style="{ backgroundColor: row.tag.color }" />
						</span>
					</template>
					<template v-if="row.tag.count != null" #counter>
						<NcCounterBubble :count="row.tag.count" />
					</template>
					<template #actions>
						<NcActionButton
							:aria-label="isTagHidden(row.tag.id) ? t('merlin', 'Show tag') : t('merlin', 'Hide tag')"
							:title="isTagHidden(row.tag.id) ? t('merlin', 'Show tag') : t('merlin', 'Hide tag')"
							@click="$emit('toggle-tag-hidden', row.tag.id)">
							<template #icon>
								<EyeOffOutline v-if="isTagHidden(row.tag.id)" :size="20" />
								<EyeOutline v-else :size="20" />
							</template>
							{{ isTagHidden(row.tag.id) ? t('merlin', 'Show tag') : t('merlin', 'Hide tag') }}
						</NcActionButton>
						<NcActionButton
							:aria-label="t('merlin', 'Delete tag')"
							:title="t('merlin', 'Delete tag')"
							@click="$emit('delete-tag', row.tag.id)">
							<template #icon>
								<TrashCanOutline :size="20" />
							</template>
							{{ t('merlin', 'Delete tag') }}
						</NcActionButton>
						<NcActionButton
							:aria-label="t('merlin', 'Move to…')"
							@click="tagToMove = row.tag">
							<template #icon>
								<FolderMoveOutline :size="20" />
							</template>
							{{ t('merlin', 'Move to…') }}
						</NcActionButton>
					</template>
				</NcAppNavigationItem>

				<!-- Show all / less toggle -->
				<NcAppNavigationItem
					v-if="!tagQuery && filteredTags.length > collapsedRestLimit"
					class="tags-show-all"
					:name="showAllTags
						? t('merlin', 'Show less')
						: n('merlin', 'Show all {count} tag', 'Show all {count} tags', filteredTags.length, { count: filteredTags.length })"
					@click="showAllTags = !showAllTags">
					<template #icon>
						<ChevronUp v-if="showAllTags" :size="20" />
						<ChevronDown v-else :size="20" />
					</template>
				</NcAppNavigationItem>

				<!-- Empty state -->
				<li v-if="tagQuery && filteredTags.length === 0" class="tags-empty">
					{{ t('merlin', 'No tags matching "{query}"', { query: tagQuery }) }}
				</li>
			</template>
		</template>

		<!-- Settings pinned to the bottom like in other Nextcloud apps -->
		<template #footer>
			<ul class="sidebar-footer">
				<li class="sidebar-separator sidebar-separator--footer" aria-hidden="true" />
				<NcAppNavigationItem
					:name="t('merlin', 'Reminders')"
					:active="view === 'reminders'"
					@click="$emit('open-reminders')">
					<template #icon>
						<BellOutline :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem
					v-for="link in manageLinks"
					:key="link.id"
					:name="link.name"
					:href="link.href">
					<template #icon>
						<component :is="link.icon" :size="20" />
					</template>
				</NcAppNavigationItem>
				<NcAppNavigationItem
					:name="t('merlin', 'Settings')"
					:active="view === 'settings'"
					@click="$emit('open-settings')">
					<template #icon>
						<Cog :size="20" />
					</template>
				</NcAppNavigationItem>
				<!-- Konto nur standalone, in Nextcloud verwaltet er sich selbst -->
				<NcAppNavigationItem
					v-for="link in sessionLinks"
					:key="link.id"
					:name="link.name"
					:href="link.href">
					<template #icon>
						<component :is="link.icon" :size="20" />
					</template>
				</NcAppNavigationItem>
			</ul>
		</template>

		<MoveTagDialog
			v-if="tagToMove"
			:tag="tagToMove"
			:tags="tags"
			@close="onMoveTagClose" />
	</NcAppNavigation>
</template>

<script>
import {
	NcAppNavigation,
	NcAppNavigationCaption,
	NcAppNavigationItem,
	NcButton,
	NcCounterBubble,
	NcActionButton,
	NcTextField,
} from '@nextcloud/vue'

import InboxOutline from 'vue-material-design-icons/InboxOutline.vue'
import Star from 'vue-material-design-icons/Star.vue'
import Archive from 'vue-material-design-icons/Archive.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import PlayCircleOutline from 'vue-material-design-icons/PlayCircleOutline.vue'
import Headphones from 'vue-material-design-icons/Headphones.vue'
import TextBox from 'vue-material-design-icons/TextBox.vue'
import Video from 'vue-material-design-icons/Video.vue'
import FolderOutline from 'vue-material-design-icons/FolderOutline.vue'
import Cog from 'vue-material-design-icons/Cog.vue'
import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import AccountCircleOutline from 'vue-material-design-icons/AccountCircleOutline.vue'
import FilterCogOutline from 'vue-material-design-icons/FilterCogOutline.vue'
import ShieldAccountOutline from 'vue-material-design-icons/ShieldAccountOutline.vue'
import Logout from 'vue-material-design-icons/Logout.vue'
import { markRaw } from 'vue'
import { accountLinks } from '../platform/index.js'
import EyeOutline from 'vue-material-design-icons/EyeOutline.vue'
import EyeOffOutline from 'vue-material-design-icons/EyeOffOutline.vue'
import Magnify from 'vue-material-design-icons/Magnify.vue'
import ChevronDown from 'vue-material-design-icons/ChevronDown.vue'
import ChevronUp from 'vue-material-design-icons/ChevronUp.vue'
import ChevronRight from 'vue-material-design-icons/ChevronRight.vue'
import FolderMoveOutline from 'vue-material-design-icons/FolderMoveOutline.vue'
import MoveTagDialog from './MoveTagDialog.vue'
import { childrenMap, descendantIds, tagPath } from '../tag-tree'

// Unfolded parent tags, remembered per browser.
const EXPANDED_KEY = 'merlin_expanded_tags'

/**
 * @return {Set<number>}
 */
function loadExpanded() {
	try {
		const parsed = JSON.parse(localStorage.getItem(EXPANDED_KEY) || '[]')
		return new Set(Array.isArray(parsed) ? parsed : [])
	} catch {
		return new Set()
	}
}

/**
 * Media type ('pages' | 'videos' | 'audio' | 'files') of a filter such as 'audio-favorites'.
 *
 * @param {string|null} filter Active sidebar filter
 * @return {string|null}
 */
function groupOf(filter) {
	const group = (filter || '').split('-')[0]
	return ['pages', 'videos', 'audio', 'files'].includes(group) ? group : null
}

export default {
	name: 'Sidebar',

	components: {
		NcAppNavigation,
		NcAppNavigationCaption,
		NcAppNavigationItem,
		NcButton,
		NcCounterBubble,
		NcActionButton,
		NcTextField,
		InboxOutline,
		Star,
		Archive,
		Plus,
		TrashCanOutline,
		PlayCircleOutline,
		Headphones,
		FolderOutline,
		Cog,
		BellOutline,
		EyeOutline,
		EyeOffOutline,
		Magnify,
		ChevronDown,
		ChevronUp,
		ChevronRight,
		FolderMoveOutline,
		MoveTagDialog,
	},

	props: {
		tags: {
			type: Array,
			required: true,
		},
		counts: {
			type: Object,
			required: true,
		},
		currentFilter: {
			type: String,
			default: null,
		},
		currentTagId: {
			type: [Number, String],
			default: null,
		},
		// Ids of tags hidden from the article list (setting excludedTagIds).
		hiddenTagIds: {
			type: Set,
			default: () => new Set(),
		},
		// Which main view is active ('list' | 'reader' | 'settings' | 'account' | 'admin' | 'reminders'). Used to
		// highlight the two footer entries, since opening them clears
		// currentFilter rather than setting it to 'settings'.
		view: {
			type: String,
			default: 'list',
		},
		// Number of tags to render before the "Show all" toggle.
		collapsedRestLimit: {
			type: Number,
			default: 8,
		},
	},

	emits: [
		'add-article',
		'filter',
		'filter-tag',
		'delete-tag',
		'toggle-tag-hidden',
		'move-tag',
		'open-settings',
		'open-account',
		'open-reminders',
	],

	data() {
		return {
			tagQuery: '',
			showAllTags: false,
			expandedTagIds: loadExpanded(),
			// Tag whose "Move to…" dialog is open.
			tagToMove: null,
			// Media type shown in the tabs ('pages' | 'videos' | 'audio' | 'files').
			// Follows the active filter; a tag filter leaves it unchanged.
			menuGroup: groupOf(this.currentFilter) || 'pages',
		}
	},

	watch: {
		currentFilter(filter) {
			const group = groupOf(filter)
			if (group) this.menuGroup = group
		},
		// The active tag stays visible: unfold its parents.
		currentTagId: {
			immediate: true,
			handler(tagId) {
				const byId = new Map(this.tags.map(t => [t.id, t]))
				let parent = byId.get(byId.get(tagId)?.parentId)
				let changed = false
				while (parent && !this.expandedTagIds.has(parent.id)) {
					this.expandedTagIds.add(parent.id)
					changed = true
					parent = byId.get(parent.parentId)
				}
				if (changed) this.saveExpanded()
			},
		},
	},

	methods: {
		/**
		 * The platform's links among `ids`, in that order, with label and icon.
		 *
		 * @param {string[]} ids
		 * @return {Array<{id: string, href: string, name: string, icon: object}>}
		 */
		footerLinks(ids) {
			const labels = {
				account: [this.t('merlin', 'Account'), AccountCircleOutline],
				contentFilters: [this.t('merlin', 'My content filters'), FilterCogOutline],
				admin: [this.t('merlin', 'Administration'), ShieldAccountOutline],
				logout: [this.t('merlin', 'Log out'), Logout],
			}
			const links = accountLinks()
			return ids
				.map((id) => links.find((link) => link.id === id))
				.filter(Boolean)
				.map((link) => ({ ...link, name: labels[link.id][0], icon: markRaw(labels[link.id][1]) }))
		},
		selectTab(group) {
			this.menuGroup = group
			this.$emit('filter', `${group}-unread`)
		},
		isTagHidden(tagId) {
			return this.hiddenTagIds.has(tagId)
		},
		// Dimmed: hidden itself or below a hidden tag (hiding includes sub-tags).
		isTagDimmed(tagId) {
			return this.inheritedHiddenTagIds.has(tagId)
		},
		isExpanded(tagId) {
			return this.expandedTagIds.has(tagId)
		},
		toggleExpanded(tagId) {
			if (this.expandedTagIds.has(tagId)) this.expandedTagIds.delete(tagId)
			else this.expandedTagIds.add(tagId)
			this.saveExpanded()
		},
		saveExpanded() {
			try {
				localStorage.setItem(EXPANDED_KEY, JSON.stringify([...this.expandedTagIds]))
			} catch {
				// storage unavailable (private mode): folding still works for this visit
			}
		},
		onMoveTagClose(parentId) {
			const tag = this.tagToMove
			this.tagToMove = null
			if (tag && parentId !== undefined) {
				// Unfold the new parent so the moved tag stays in sight.
				if (parentId !== null && !this.expandedTagIds.has(parentId)) {
					this.expandedTagIds.add(parentId)
					this.saveExpanded()
				}
				this.$emit('move-tag', { tagId: tag.id, parentId })
			}
		},
	},

	computed: {
		// The sidebar takes the colours of the reading mode. 'auto' adds no
		// class: it keeps the look of Nextcloud or the system.
		themeClass() {
			const theme = this.$store.state.settings?.theme
			return ['light', 'dark', 'sepia'].includes(theme) ? `merlin-sidebar--${theme}` : null
		},
		// Above "Settings": content filters and administration.
		manageLinks() {
			return this.footerLinks(['contentFilters', 'admin'])
		},
		// Below "Settings": account (standalone only) and log out.
		sessionLinks() {
			return this.footerLinks(['account', 'logout'])
		},
		mediaTabs() {
			return [
				{ group: 'pages', label: this.t('merlin', 'Text'), icon: markRaw(TextBox) },
				{ group: 'videos', label: this.t('merlin', 'Video'), icon: markRaw(Video) },
				{ group: 'audio', label: this.t('merlin', 'Audio'), icon: markRaw(Headphones) },
				{ group: 'files', label: this.t('merlin', 'Files'), icon: markRaw(FolderOutline) },
			]
		},
		// Views of the selected media type, in the same order as on iOS.
		groupFilters() {
			const group = this.menuGroup
			const counts = this.counts[group] || {}
			const unreadLabel = {
				pages: this.t('merlin', 'Unread'),
				videos: this.t('merlin', 'Unwatched'),
				audio: this.t('merlin', 'Not listened'),
				files: this.t('merlin', 'Not opened'),
			}[group]
			const unreadIcon = {
				pages: 'InboxOutline',
				videos: 'PlayCircleOutline',
				audio: 'Headphones',
				files: 'FolderOutline',
			}[group]
			return [
				{ filter: `${group}-unread`, label: unreadLabel, icon: unreadIcon, count: counts.unread },
				{ filter: `${group}-favorites`, label: this.t('merlin', 'Favorites'), icon: 'Star', count: counts.favorites },
				{ filter: `${group}-archived`, label: this.t('merlin', 'Archived'), icon: 'Archive', count: counts.archived },
			]
		},
		tagChildren() {
			return childrenMap(this.tags)
		},
		inheritedHiddenTagIds() {
			const hidden = new Set()
			for (const id of this.hiddenTagIds) {
				hidden.add(id)
				for (const child of descendantIds(this.tags, id, this.tagChildren)) hidden.add(child)
			}
			return hidden
		},
		// Rows to render: the tree with folded branches left out, or while
		// searching every match flat, labelled with its path.
		filteredTags() {
			const q = this.tagQuery.trim().toLowerCase()
			if (q) {
				return this.tags
					.filter(t => (t.name || '').toLowerCase().includes(q))
					.map(tag => ({ tag, depth: 0, hasChildren: false, label: tagPath(this.tags, tag) }))
					.sort((a, b) => a.label.localeCompare(b.label))
			}
			const rows = []
			const walk = (parentId, depth) => {
				for (const tag of this.tagChildren.get(parentId) || []) {
					const hasChildren = this.tagChildren.has(tag.id)
					rows.push({ tag, depth, hasChildren, label: tag.name })
					if (hasChildren && this.expandedTagIds.has(tag.id)) walk(tag.id, depth + 1)
				}
			}
			walk(null, 0)
			return rows
		},
		visibleTags() {
			if (this.tagQuery || this.showAllTags) return this.filteredTags
			return this.filteredTags.slice(0, this.collapsedRestLimit)
		},
	},
}
</script>

<style scoped>
/* Nextcloud's sidebar is translucent over the theme background, where its
   opaque hover and border greys look white. Tints of the accent and the text
   colour take on whatever lies behind, in light and dark. */
/* The variables are set on the list and the footer, not on the sidebar
   itself: the collapse button sits inside the sidebar but lies over the page. */
.merlin-sidebar {
	--merlin-sidebar-space: calc(var(--default-grid-baseline, 4px) * 2);
	--merlin-sidebar-row: var(--default-grid-baseline, 4px);
}

/* Reading modes, the same paper and ink as the reader. --merlin-sidebar-tone
   keeps the user's accent colour readable on each of them. */
.merlin-sidebar--light {
	--merlin-sidebar-paper: #ffffff;
	--merlin-sidebar-ink: #222222;
	--merlin-sidebar-muted: #6b6b6b;
	--merlin-sidebar-tone: #000 15%;
}

.merlin-sidebar--dark {
	--merlin-sidebar-paper: #000000;
	--merlin-sidebar-ink: #e0e0e0;
	--merlin-sidebar-muted: #a0a0a0;
	--merlin-sidebar-tone: #fff 35%;
}

.merlin-sidebar--sepia {
	--merlin-sidebar-paper: #f4ecd8;
	--merlin-sidebar-ink: #5b4636;
	--merlin-sidebar-muted: #7d6a58;
	--merlin-sidebar-tone: #000 15%;
}

.merlin-sidebar--light,
.merlin-sidebar--dark,
.merlin-sidebar--sepia {
	background: var(--merlin-sidebar-paper) !important;
}

.merlin-sidebar :deep(.app-navigation__list),
.merlin-sidebar .sidebar-footer {
	--merlin-sidebar-accent: var(--color-primary-element);
	--color-background-hover: color-mix(in srgb, var(--color-primary-element) 10%, transparent);
	--merlin-sidebar-line: color-mix(in srgb, var(--color-main-text) 15%, transparent);
}

.merlin-sidebar--light :deep(.app-navigation__list),
.merlin-sidebar--light .sidebar-footer,
.merlin-sidebar--dark :deep(.app-navigation__list),
.merlin-sidebar--dark .sidebar-footer,
.merlin-sidebar--sepia :deep(.app-navigation__list),
.merlin-sidebar--sepia .sidebar-footer {
	--color-main-background: var(--merlin-sidebar-paper);
	--color-main-text: var(--merlin-sidebar-ink);
	--color-text-maxcontrast: var(--merlin-sidebar-muted);
	--color-border-maxcontrast: var(--merlin-sidebar-muted);
	--merlin-sidebar-accent: color-mix(in srgb, var(--color-primary-element), var(--merlin-sidebar-tone));
	color: var(--merlin-sidebar-ink);
}

/* On black a tint of the accent barely shows. */
.merlin-sidebar--dark :deep(.app-navigation__list),
.merlin-sidebar--dark .sidebar-footer {
	--color-background-hover: color-mix(in srgb, #fff 12%, transparent);
}

/* One spacing scale for the whole sidebar, the same in Nextcloud and
   standalone: --merlin-sidebar-space around the edges and on both sides of
   every line, --merlin-sidebar-row between rows. Lines are as wide as the rows.
   The margins below subtract the row gap the list adds by itself. */
:deep(.app-navigation__list) {
	gap: var(--merlin-sidebar-row) !important;
	margin-block: 0 !important;
	padding: 0 var(--merlin-sidebar-space) var(--merlin-sidebar-space) !important;
}

.sidebar-new-article {
	box-sizing: border-box;
	width: 100%;
	padding-block: var(--merlin-sidebar-space);
	margin-bottom: calc(var(--merlin-sidebar-space) - var(--merlin-sidebar-row));
	border-bottom: 1px solid var(--merlin-sidebar-line);
	list-style: none;
}

/* Flat like the tabs below: theme colour text, no filled box. */
.new-article-btn {
	width: 100%;
	color: var(--merlin-sidebar-accent) !important;
}

/* ── Media type tabs (Text/Video/Audio) ───────────────────────────── */
.media-tabs-row {
	list-style: none;
	margin-bottom: calc(var(--merlin-sidebar-space) - var(--merlin-sidebar-row));
}

.media-tabs {
	display: flex;
	border-bottom: 1px solid var(--merlin-sidebar-line);
}

.media-tab {
	display: flex;
	flex: 1;
	align-items: center;
	justify-content: center;
	gap: 6px;
	min-width: 0;
	height: var(--default-clickable-area, 34px);
	/* Nextcloud's core styles give every button a margin of its own. */
	margin: 0 !important;
	padding: 0 8px;
	border: 0;
	border-bottom: 2px solid transparent;
	border-radius: 0;
	background: transparent;
	font: inherit;
	font-weight: 500;
	color: var(--color-text-maxcontrast);
	cursor: pointer;
}

/* The active tab takes the room its name needs. */
.media-tab.is-active {
	flex: 0 1 auto;
	padding: 0 14px;
}

.media-tab__label {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

/* Nextcloud's button styles would otherwise add a grey box and dark border. */
.media-tab:hover,
.media-tab:active {
	background: var(--color-background-hover) !important;
}

.media-tab:not(.is-active):hover,
.media-tab:not(.is-active):active,
.media-tab:not(.is-active):focus {
	border-bottom-color: transparent !important;
}

.media-tab:focus-visible {
	outline: 2px solid var(--merlin-sidebar-accent);
	outline-offset: -2px;
}

.media-tab.is-active,
.media-tab.is-active:hover,
.media-tab.is-active:active,
.media-tab.is-active:focus {
	color: var(--merlin-sidebar-accent);
	border-bottom-color: var(--merlin-sidebar-accent) !important;
}

/* ── Views, tags and footer entries ───────────────────────────────── */
.sidebar-separator {
	list-style: none;
	margin-block: calc(var(--merlin-sidebar-space) - var(--merlin-sidebar-row));
	border-top: 1px solid var(--merlin-sidebar-line);
}

/* The current entry is marked like the active tab, by the theme colour alone:
   no filled row, no bar at the side. The repeated class outranks the
   !important rules of NcAppNavigationItem. */
:deep(.app-navigation-entry-wrapper .app-navigation-entry.app-navigation-entry.app-navigation-entry.active) {
	background-color: transparent !important;
}

:deep(.app-navigation-entry-wrapper .app-navigation-entry.app-navigation-entry.app-navigation-entry.active:hover) {
	background-color: var(--color-background-hover) !important;
}

:deep(.app-navigation-entry.app-navigation-entry.active::before) {
	display: none;
}

:deep(.app-navigation-entry.app-navigation-entry.active *) {
	color: var(--merlin-sidebar-accent) !important;
	font-weight: 600;
}

/* The caption brings its own margins, the line above already spaces it. */
:deep(.app-navigation-caption) {
	height: var(--default-clickable-area, 34px);
	margin: 0 !important;
}

.view-filter :deep(.app-navigation-entry:not(.active) *) {
	color: var(--color-text-maxcontrast);
}

:deep(.counter-bubble__counter) {
	background: transparent !important;
}

/* ── Tags ─────────────────────────────────────────────────────────── */
.tags-search-row {
	list-style: none;
	padding-bottom: var(--default-grid-baseline, 4px);
}

/* Colored dot in the 20px icon box, same size as NcAppNavigationIconBullet */
.tag-dot {
	display: block;
	width: 14px;
	height: 14px;
	margin: 3px;
	border-radius: 50%;
}

/* Sub-tags are indented by their depth; the icon box holds the fold
   chevron (or its space) and the colored dot. */
.tag-row {
	padding-inline-start: calc(var(--tag-depth, 0) * 16px);
}

.tag-icon {
	display: flex;
	align-items: center;
}

/* Every tag row reserves the chevron slot left of the dot, so dots and
   names line up whether a tag has sub-tags or not. */
.tag-fold {
	display: flex;
	flex: none;
	align-items: center;
	justify-content: center;
	width: 14px;
	height: 20px;
	border-radius: 4px;
	color: var(--color-text-maxcontrast);
}

.tag-fold--toggle {
	cursor: pointer;
}

.tag-fold--toggle:hover,
.tag-fold--toggle:focus-visible {
	color: var(--color-main-text);
}

/* Inline buttons (eye, trash) and the "…" menu toggle of a tag stay without
   background on hover, click and while the menu is open; only the icon
   shows the interaction. Nextcloud sets these backgrounds with !important
   (hovering the action area greys all buttons), so the doubled class wins
   on specificity regardless of stylesheet order. */
.tag-row.tag-row :deep(.app-navigation-entry .app-navigation-entry__actions .button-vue),
.tag-row.tag-row :deep(.app-navigation-entry .app-navigation-entry__actions .button-vue:hover),
.tag-row.tag-row :deep(.app-navigation-entry .app-navigation-entry__actions .button-vue:active),
.tag-row.tag-row :deep(.app-navigation-entry .app-navigation-entry__actions .button-vue:focus-visible),
.tag-row.tag-row :deep(.app-navigation-entry .app-navigation-entry__actions:hover .button-vue),
.tag-row.tag-row :deep(.app-navigation-entry.active .app-navigation-entry__actions:hover .button-vue),
.tag-row.tag-row :deep(.app-navigation-entry .action-item--open .action-item__menutoggle) {
	background-color: transparent !important;
}

/* Eye, trash and menu only while the row is hovered, reached by keyboard or
   its menu is open. Touch screens can't hover, there they stay visible. */
@media (hover: hover) {
	.tag-row :deep(.app-navigation-entry:not(:hover):not(:has(:focus-visible)):not(:has(.app-navigation-entry__actions [aria-expanded="true"])) .app-navigation-entry__actions) {
		opacity: 0;
		pointer-events: none;
	}
}

.tag-icon .tag-dot {
	margin-inline: 1px 5px;
}

/* Hidden tags stay listed (so they can be shown again) but are dimmed */
.is-hidden-tag :deep(.app-navigation-entry__name),
.is-hidden-tag .tag-dot {
	opacity: 0.5;
}

.tags-show-all :deep(.app-navigation-entry__name) {
	color: var(--color-text-maxcontrast);
}

.tags-empty {
	list-style: none;
	padding: var(--default-grid-baseline, 4px) calc(var(--default-grid-baseline, 4px) * 3);
	color: var(--color-text-maxcontrast);
}

/* ── Footer ───────────────────────────────────────────────────────── */
.sidebar-footer {
	display: flex;
	flex-direction: column;
	gap: var(--merlin-sidebar-row);
	margin: 0 !important;
	padding: 0 var(--merlin-sidebar-space) var(--merlin-sidebar-space);
}

/* The footer starts with its line; below it the same room as everywhere. */
.sidebar-separator--footer {
	margin-block: 0 calc(var(--merlin-sidebar-space) - var(--merlin-sidebar-row));
}
</style>

<style>
/* Not scoped: the page beside the sidebar is not part of this component. With
   the sidebar in the reading colours, sidebar and page are one sheet: no
   rounded corners and no light edge between them, only a faint line. */
.merlin-sidebar--light ~ .app-content { --merlin-edge: color-mix(in srgb, #222222 12%, #ffffff); }
.merlin-sidebar--dark ~ .app-content { --merlin-edge: color-mix(in srgb, #e0e0e0 12%, #000000); }
.merlin-sidebar--sepia ~ .app-content { --merlin-edge: color-mix(in srgb, #5b4636 12%, #f4ecd8); }

.merlin-sidebar:is(.merlin-sidebar--light, .merlin-sidebar--dark, .merlin-sidebar--sepia):not(.app-navigation--closed) ~ .app-content {
	border-start-start-radius: 0 !important;
	border-end-start-radius: 0 !important;
	border-inline-start: 1px solid var(--merlin-edge) !important;
}

/* In the reader the collapse button lies on the same paper. */
.reader-mode .merlin-sidebar--light .app-navigation-toggle { background-color: #ffffff !important; color: #222222 !important; }
.reader-mode .merlin-sidebar--dark .app-navigation-toggle { background-color: #000000 !important; color: #e0e0e0 !important; }
.reader-mode .merlin-sidebar--sepia .app-navigation-toggle { background-color: #f4ecd8 !important; color: #5b4636 !important; }
</style>
