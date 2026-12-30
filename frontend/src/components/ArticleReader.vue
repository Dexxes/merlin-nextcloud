<template>
	<div class="article-reader merlin-print-root" :class="readerClasses">

		<!-- Bottom-center floating dock (Desktop only) — replaces the former left/right panels.
		     Colored with the user's accent color; only the highest-priority actions live
		     here (back, archive, favorite, share). Everything else sits behind "More". -->
		<div v-if="!isMobile" ref="dockRef" class="reader-dock" :style="dockStyle">
			<NcButton
				class="dock-btn"
				:title="t('merlin', 'Back to list')"
				@click="$emit('close')">
				<template #icon>
					<ArrowLeft :size="18" />
				</template>
			</NcButton>

			<div class="dock-divider" />

			<NcButton
				class="dock-btn"
				:title="t('merlin', 'Archive and return to list')"
				@click="archiveAndClose">
				<template #icon>
					<ArchiveArrowDown :size="18" />
				</template>
			</NcButton>

			<NcButton
				class="dock-btn"
				:title="isFavoriteFromStore ? t('merlin', 'Remove from favorites') : t('merlin', 'Add to favorites')"
				@click="toggleFavoriteStatus">
				<template #icon>
					<Star v-if="isFavoriteFromStore" :size="18" class="fav-btn--active" />
					<StarOutline v-else :size="18" />
				</template>
			</NcButton>

			<!-- Share dropdown -->
			<div ref="shareWrapperRef" class="share-wrapper">
				<NcButton
					class="dock-btn"
					:title="t('merlin', 'Share article')"
					:class="{ 'share-btn--active': shareMenuOpen }"
					@click.stop="toggleShareMenu">
					<template #icon>
						<ShareVariant :size="18" />
					</template>
				</NcButton>

				<Teleport to="body">
					<div
						v-if="shareMenuOpen"
						class="export-backdrop"
						@click="shareMenuOpen = false" />
					<ul
						v-if="shareMenuOpen"
						role="menu"
						class="export-menu"
						:class="{ 'share-menu--mobile': isMobile, 'dark-mode': isDarkMode }"
						:style="shareMenuStyle">
						<li v-if="hasNativeShare" role="menuitem" @click="nativeShare(); shareMenuOpen = false">
							<ShareVariant :size="16" />
							<span>{{ t('merlin', 'Share…') }}</span>
						</li>
						<li role="menuitem" @click="copyLink(); shareMenuOpen = false">
							<ContentCopy :size="16" />
							<span>{{ t('merlin', 'Copy link') }}</span>
						</li>
						<li role="menuitem" @click="shareByEmail(); shareMenuOpen = false">
							<Email :size="16" />
							<span>{{ t('merlin', 'Send by email') }}</span>
						</li>
						<li role="menuitem" @click="shareToBluesky(); shareMenuOpen = false">
							<Butterfly :size="16" />
							<span>{{ t('merlin', 'Share to Bluesky') }}</span>
						</li>
						<li role="menuitem" @click="shareToMastodon(); shareMenuOpen = false">
							<Mastodon :size="16" />
							<span>{{ t('merlin', 'Share to Mastodon') }}</span>
						</li>
						<li role="menuitem" @click="shareMenuOpen = false; shareLinkDialogOpen = true">
							<LinkVariant :size="16" />
							<span>{{ t('merlin', 'Public link…') }}</span>
						</li>
					</ul>
				</Teleport>
			</div>

			<!-- Kommentare: Threads an Markierungen und zum ganzen Artikel -->
			<span class="comment-dock">
				<NcButton
					class="dock-btn comment-dock-btn"
					:title="t('merlin', 'Comments')"
					:class="{ 'share-btn--active': commentsOpen }"
					@click.stop="toggleComments">
					<template #icon>
						<CommentTextOutline :size="18" />
					</template>
				</NcButton>
				<span v-if="commentCount > 0" class="comment-dock-count" aria-hidden="true">{{ commentCount > 99 ? '99+' : commentCount }}</span>
			</span>

			<div class="dock-divider" />

			<!-- More: everything else (appearance, tags, export, delete) -->
			<NcButton
				class="dock-btn"
				:title="t('merlin', 'More options')"
				:class="{ 'more-btn--active': moreMenuOpen }"
				@click.stop="toggleMoreMenu">
				<template #icon>
					<DotsHorizontal :size="18" />
				</template>
			</NcButton>

			<Teleport to="body">
				<div v-if="moreMenuOpen" class="export-backdrop" @click="moreMenuOpen = false" />
				<ul
					v-if="moreMenuOpen"
					role="menu"
					class="export-menu dock-anchored-menu"
					:class="{ 'dark-mode': isDarkMode }"
					:style="dockAnchoredMenuStyle">
					<li role="menuitem" @click="toggleDarkMode(); moreMenuOpen = false">
						<WeatherNight v-if="!isDarkMode" :size="16" />
						<WhiteBalanceSunny v-else :size="16" />
						<span>{{ isDarkMode ? t('merlin', 'Switch to light mode') : t('merlin', 'Switch to dark mode') }}</span>
					</li>
					<li role="menuitem" @click="cycleFontSize(); moreMenuOpen = false">
						<FormatFontSizeIncrease :size="16" />
						<span>{{ t('merlin', 'Adjust font size') }}</span>
					</li>
					<li v-if="canReadAloud" role="menuitem" @click="moreMenuOpen = false; toggleReadAloud()">
						<VolumeHigh :size="16" />
						<span>{{ isReadingAloud ? t('merlin', 'Stop reading aloud') : t('merlin', 'Read aloud') }}</span>
					</li>
					<li role="menuitem" @click="moreMenuOpen = false; reminderDialogOpen = true">
						<BellOutline :size="16" />
						<span>{{ t('merlin', 'Remind me') }}</span>
					</li>
					<li role="menuitem" @click="moreMenuOpen = false; openTagMenu()">
						<Tag :size="16" />
						<span>{{ t('merlin', 'Manage tags') }}</span>
					</li>
					<li v-if="article.fileId" role="menuitem" @click="moreMenuOpen = false; renameFile()">
						<Pencil :size="16" />
						<span>{{ t('merlin', 'Rename…') }}</span>
					</li>
					<li role="menuitem" @click="exportHtml(); moreMenuOpen = false">
						<Download :size="16" />
						<span>{{ t('merlin', 'Export as HTML') }}</span>
					</li>
					<li role="menuitem" @click="moreMenuOpen = false; print()">
						<Printer :size="16" />
						<span>{{ t('merlin', 'Print') }}</span>
					</li>
					<li v-if="archiveUrl" role="menuitem" @click="openViaArchive(); moreMenuOpen = false">
						<Archive :size="16" />
						<span>{{ t('merlin', 'Open via archive.ph') }}</span>
					</li>
					<li role="menuitem" @click="openReportDialog(); moreMenuOpen = false">
						<AlertCircleOutline :size="16" />
						<span>{{ t('merlin', 'Report incorrectly displayed article') }}</span>
					</li>
					<li role="menuitem" class="more-menu-danger" @click="confirmDelete(); moreMenuOpen = false">
						<Delete :size="16" /><span>{{ t('merlin', 'Delete article') }}</span>
					</li>
				</ul>
			</Teleport>

			<!-- Tag picker (opened from the More menu; shares the desktop dock anchor) -->
			<Teleport to="body">
				<div v-if="tagMenuOpen" class="export-backdrop" @click="tagMenuOpen = false" />
				<ul
					v-if="tagMenuOpen"
					role="menu"
					class="export-menu"
					:class="{ 'tag-menu--mobile': isMobile, 'dock-anchored-menu': !isMobile, 'dark-mode': isDarkMode }"
					:style="!isMobile ? dockAnchoredMenuStyle : null">
					<li v-if="allTags.length === 0" role="none" class="tag-menu-empty">
						<span>{{ t('merlin', 'No tags defined yet') }}</span>
					</li>
					<!-- Sub-tags indented below their parent (nested tags) -->
					<li
						v-for="{ tag, depth } in tagRows"
						:key="tag.id"
						role="menuitemcheckbox"
						:aria-checked="articleHasTag(tag)"
						:style="depth ? { paddingInlineStart: `calc(var(--tag-menu-inset, 12px) + ${depth * 16}px)` } : null"
						@click="handleTagToggle(tag)">
						<span class="tag-color-dot" :style="{ backgroundColor: tag.color }" />
						<span class="tag-name">{{ tag.name }}</span>
						<Check v-if="articleHasTag(tag)" :size="16" class="tag-check" />
					</li>

					<!-- New tag form -->
					<li role="none" class="tag-new-form" @click.stop>
						<input
							v-model="newTagName"
							class="tag-new-input"
							type="text"
							:placeholder="t('merlin', 'New tag…')"
							@keyup.enter="createAndAssignTag" />
						<!-- Optional parent: the new tag becomes its sub-tag -->
						<label v-if="allTags.length" class="tag-new-parent">
							<span>{{ t('merlin', 'Below') }}</span>
							<select v-model="newTagParentId" class="tag-new-input">
								<option :value="null">
									{{ t('merlin', 'Top level') }}
								</option>
								<option v-for="{ tag, depth } in tagRows" :key="tag.id" :value="tag.id">
									{{ '\u00a0\u00a0\u00a0'.repeat(depth) + tag.name }}
								</option>
							</select>
						</label>
						<div class="tag-new-row">
							<div class="tag-new-swatches">
								<span
									v-for="color in tagColors"
									:key="color"
									class="tag-new-swatch"
									:class="{ 'tag-new-swatch--active': newTagColor === color }"
									:style="{ backgroundColor: color }"
									@click.stop="newTagColor = color" />
							</div>
							<button
								class="tag-new-btn"
								:disabled="!newTagName.trim()"
								@click.stop="createAndAssignTag">+</button>
						</div>
					</li>
				</ul>
			</Teleport>
		</div>

		<!-- Mobile bottom toolbar (≤768px) — drei gleichbreite Buttons.
		     Blendet beim Runterscrollen aus, beim Hochscrollen / am Artikelende wieder ein
		     (gleiches Verhalten wie showBottomBar in ArticleReaderView.swift). -->
		<div v-if="isMobile" class="mobile-toolbar" :class="{ 'mobile-toolbar--hidden': !showBottomBar }">
			<NcButton
				:title="t('merlin', 'Back to list')"
				@click="$emit('close')">
				<template #icon><ArrowLeft :size="20" /></template>
			</NcButton>

			<NcButton
				:title="t('merlin', 'Archive and return to list')"
				@click="archiveAndClose">
				<template #icon><ArchiveArrowDown :size="20" /></template>
			</NcButton>

			<NcButton
				:title="t('merlin', 'Comments')"
				@click.stop="toggleComments">
				<template #icon><CommentTextOutline :size="20" /></template>
				<template v-if="commentCount > 0">{{ commentCount }}</template>
			</NcButton>

			<NcButton
				:title="t('merlin', 'More options')"
				@click.stop="mobileMoreOpen = !mobileMoreOpen">
				<template #icon><DotsHorizontal :size="20" /></template>
			</NcButton>
		</div>

		<!-- Mobile „Mehr"-Menü — enthält auch Teilen + Erscheinungsbild, die früher eigene Buttons in der Bottom-Bar waren -->
		<Teleport to="body">
			<div v-if="mobileMoreOpen" class="export-backdrop" @click="mobileMoreOpen = false" />
			<ul v-if="mobileMoreOpen" role="menu" class="export-menu mobile-more-menu" :class="{ 'dark-mode': isDarkMode }">
				<li role="menuitem" @click="toggleFavoriteStatus(); mobileMoreOpen = false">
					<Star v-if="isFavoriteFromStore" :size="16" class="fav-btn--active" />
					<StarOutline v-else :size="16" />
					<span>{{ isFavoriteFromStore ? t('merlin', 'Remove from favorites') : t('merlin', 'Add to favorites') }}</span>
				</li>

				<li v-if="canReadAloud" role="menuitem" @click="mobileMoreOpen = false; toggleReadAloud()">
					<VolumeHigh :size="16" />
					<span>{{ isReadingAloud ? t('merlin', 'Stop reading aloud') : t('merlin', 'Read aloud') }}</span>
				</li>

				<li role="menuitem" @click="mobileMoreOpen = false; reminderDialogOpen = true">
					<BellOutline :size="16" />
					<span>{{ t('merlin', 'Remind me') }}</span>
				</li>
				<li role="menuitem" @click="mobileMoreOpen = false; openTagMenu()">
					<Tag :size="16" />
					<span>{{ t('merlin', 'Manage tags') }}</span>
				</li>

				<li role="menuitem" @click.stop="mobileMoreOpen = false; toggleShareMenu()">
					<ShareVariant :size="16" />
					<span>{{ t('merlin', 'Share') }}</span>
				</li>

				<li role="menuitem" @click="cycleFontSize(); mobileMoreOpen = false">
					<FormatFontSizeIncrease :size="16" />
					<span>{{ t('merlin', 'Adjust appearance') }}</span>
				</li>

				<li role="menuitem" @click="toggleDarkMode(); mobileMoreOpen = false">
					<WeatherNight v-if="!isDarkMode" :size="16" />
					<WhiteBalanceSunny v-else :size="16" />
					<span>{{ isDarkMode ? t('merlin', 'Switch to light mode') : t('merlin', 'Switch to dark mode') }}</span>
				</li>
				<li role="menuitem" @click="mobileMoreOpen = false; print()">
					<Printer :size="16" />
					<span>{{ t('merlin', 'Print') }}</span>
				</li>
				<li v-if="archiveUrl" role="menuitem" @click="openViaArchive(); mobileMoreOpen = false">
					<Archive :size="16" />
					<span>{{ t('merlin', 'Open via archive.ph') }}</span>
				</li>
				<li role="menuitem" @click="openReportDialog(); mobileMoreOpen = false">
					<AlertCircleOutline :size="16" />
					<span>{{ t('merlin', 'Report incorrectly displayed article') }}</span>
				</li>
				<li role="menuitem" class="more-menu-danger" @click="confirmDelete(); mobileMoreOpen = false">
					<Delete :size="16" /><span>{{ t('merlin', 'Delete article') }}</span>
				</li>
			</ul>
		</Teleport>

		<!-- Report-Dialog (wie in ArticleCard) — zentriertes Modal -->
		<Teleport to="body">
			<template v-if="reportDialog.visible">
				<div class="report-dialog-backdrop" @click="cancelReport" />
				<div class="report-dialog" role="dialog" aria-modal="true" @click.stop>
					<h3 class="report-dialog-title">
						<AlertCircleOutline :size="18" />
						{{ t('merlin', 'Report incorrectly displayed article') }}
					</h3>
					<p class="report-dialog-url">{{ article.url }}</p>
					<textarea
						v-model="reportDialog.comment"
						class="report-dialog-textarea"
						:placeholder="t('merlin', 'What is wrong? (optional)')"
						rows="3"
						:disabled="reportDialog.sending" />
					<p class="report-dialog-notice">
						{{ reportsForwarded
							? t('merlin', 'Goes to: the Merlin developers (merlin.dexxes.de)')
							: t('merlin', 'Goes to: the administrator of this server') }}
						<br>
						{{ reportsForwarded
							? t('merlin', 'Sent: the URL of the article, your comment and a random ID of this server. Your name and account are not sent.')
							: t('merlin', 'Stored: the URL of the article and your comment. Your name and account are not stored with it.') }}
					</p>
					<div class="report-dialog-actions">
						<button
							class="report-dialog-btn report-dialog-btn--cancel"
							:disabled="reportDialog.sending"
							@click="cancelReport">
							{{ t('merlin', 'Cancel') }}
						</button>
						<button
							class="report-dialog-btn report-dialog-btn--submit"
							:disabled="reportDialog.sending"
							@click="submitReport">
							{{ reportDialog.sending ? '…' : t('merlin', 'Report') }}
						</button>
					</div>
				</div>
			</template>
		</Teleport>

		<!-- Reading progress bar: Position (links/rechts/oben/unten) und Farbe kommen aus den Settings,
		     genau wie bei den Mobile-Apps (progressEdge / accentColor). -->
		<div
			v-if="showProgressBar"
			class="reader-progress-bar"
			:class="`reader-progress-bar--${settings.progressEdge}`"
			:style="progressBarStyle" />

		<!-- Scrollable article content -->
		<div ref="readerContent" class="reader-content">
			<article :style="articleStyles">
				<header class="article-header">
					<!-- Dachzeile: Medium (siteName bzw. Domain ohne "www.") wie die Topline im
						 ArticleReaderView der iOS-App; verlinkt auf den Originalartikel. -->
					<div v-if="kickerSite" class="article-kicker" :style="kickerStyle">
						<a
							v-if="safeArticleUrl"
							:href="safeArticleUrl"
							target="_blank"
							rel="noopener noreferrer">{{ kickerSite }}</a>
						<span v-else>{{ kickerSite }}</span>
					</div>

					<h1>{{ article.title }}</h1>

					<p v-if="article.excerpt" class="article-excerpt">{{ article.excerpt }}</p>

					<div class="article-metadata">
						<span v-if="authorLinks" class="meta-author">
							<Account :size="16" />
							<span class="meta-author__list">
								<template v-for="(a, i) in authorLinks" :key="i">
									<a
										v-if="a.url"
										class="meta-author--link"
										:href="a.url"
										target="_blank"
										rel="noopener noreferrer">{{ a.name }}</a>
									<template v-else>{{ a.name }}</template>
									<template v-if="i < authorLinks.length - 1">, </template>
								</template>
							</span>
						</span>
						<a
							v-else-if="article.author && safeAuthorUrl"
							class="meta-author meta-author--link"
							:href="safeAuthorUrl"
							target="_blank"
							rel="noopener noreferrer">
							<Account :size="16" />
							{{ article.author }}
						</a>
						<span v-else-if="article.author" class="meta-author">
							<Account :size="16" />
							{{ article.author }}
						</span>
						<span v-if="article.publishedAt" class="meta-date">
							<Calendar :size="16" />
							{{ formatDate(article.publishedAt) }}
						</span>
						<span class="meta-added" :title="t('merlin', 'The day the article was added to your list')">
							<CalendarPlus :size="16" />
							{{ formatDate(article.createdAt) }}
						</span>
						<span v-if="article.readingTime" class="meta-time">
							<Clock :size="16" />
							{{ t('merlin', '{minutes} min', { minutes: article.readingTime }) }}
						</span>
					</div>

					<!-- Nur im Ausdruck (siehe print.css): Adresse des Originals. -->
					<p v-if="safeArticleUrl" class="merlin-print-only">{{ article.url }}</p>

					<!-- Article tags -->
					<div v-if="articleTagsFromStore.length > 0" class="article-tags-row">
						<span
							v-for="tag in articleTagsFromStore"
							:key="tag.id"
							class="article-tag-chip"
							:title="tagPath(allTags, tag)"
							:style="{ backgroundColor: tag.color || '#6b7280', color: contrastColor(tag.color || '#6b7280') }">{{ tag.name }}</span>
					</div>
				</header>

				<div class="article-body" :class="{ 'has-native-media': mediaState.playable }">
					<!-- unsupportedSiteDomain: Merlin hat den Fetch abgelehnt (siehe
						 UnsupportedSiteException server-seitig) statt einen leeren/
						 kaputten Artikel zu speichern - Content ist hier immer leer,
						 ein Retry würde am selben Ergebnis nichts ändern. -->
					<NcNoteCard v-if="article.unsupportedSiteDomain" type="warning" class="article-unsupported-notice">
						<p>{{ t('merlin', 'This site ({domain}) is not supported by Merlin: it does not provide readable article text to fetch.', { domain: article.unsupportedSiteDomain }) }}</p>
						<NcButton type="error" @click="confirmDelete">
							<template #icon>
								<Delete :size="18" />
							</template>
							{{ t('merlin', 'Delete article') }}
						</NcButton>
					</NcNoteCard>

					<!-- requiresLoginDomain: Extraktion ist an einer Paywall gescheitert, für
						 deren Domain eigene Zugangsdaten hinterlegt werden können (siehe
						 SiteCredentialController/Settings.vue "Paywall subscriptions").
						 Analog zu PaywallWarningBanner in ArticleReaderView (iOS). -->
					<NcNoteCard v-else-if="article.requiresLoginDomain" type="warning" class="article-paywall-notice">
						<p>{{ t('merlin', 'This article may be behind a paywall on {domain}. The text below might be incomplete — store your subscription login for this site to let Merlin fetch the full article.', { domain: article.requiresLoginDomain }) }}</p>
						<div class="article-paywall-notice-actions">
							<NcButton type="primary" @click="$emit('open-settings')">
								<template #icon>
									<Lock :size="18" />
								</template>
								{{ t('merlin', 'Manage subscriptions') }}
							</NcButton>
							<GeniosButton :links="geniosLinks" />
						</div>
					</NcNoteCard>

					<!-- isPaywalled ohne requiresLoginDomain: Bezahlartikel erkannt, aber die
						 Domain unterstützt keinen eigenen Login (siehe Article.php-Docblock -
						 beide Felder sind nie gleichzeitig gesetzt). Analog zu
						 PaywallSubscribeBanner in ArticleReaderView (iOS). -->
					<NcNoteCard v-else-if="article.isPaywalled" type="warning" class="article-paywall-notice">
						<p>{{ t('merlin', 'This article is behind a paywall and could not be fetched in full.') }}</p>
						<div class="article-paywall-notice-actions">
							<GeniosButton :links="geniosLinks" />
							<NcButton
								v-if="article.paywallSubscribeUrl"
								type="primary"
								:href="article.paywallSubscribeUrl"
								target="_blank"
								rel="noopener noreferrer">
								<template #icon>
									<OpenInNew :size="18" />
								</template>
								{{ t('merlin', 'Subscribe') }}
							</NcButton>
							<NcButton v-if="canStoreSubscriptionLogin" type="secondary" @click="$emit('open-settings')">
								<template #icon>
									<Lock :size="18" />
								</template>
								{{ t('merlin', 'Store subscription login') }}
							</NcButton>
							<NcButton type="secondary" @click="archiveAndClose">
								<template #icon>
									<ArchiveArrowDown :size="18" />
								</template>
								{{ t('merlin', 'Archive') }}
							</NcButton>
						</div>
					</NcNoteCard>

					<!-- Bei abspielbarem Medium (Video, Audio, Embed) ersetzt der
						MediaPlayer das Hero-Bild: bei Video dient es als Poster,
						bei Audio als Cover (siehe :poster-url unten), bei Embeds
						zeigt der Player sein eigenes Vorschaubild - dann nicht
						zusätzlich separat darüber anzeigen. Die Bildunterschrift
						zeigt der Player selbst.

						data-hl-flatten: der Hero/Rest-Split (siehe heroAndRestContent) und der
						dazwischen eingefügte MediaPlayer sind rein präsentationell - sie
						existieren nicht im rohen article-content-HTML, gegen das Highlight-XPaths
						auf anderen Plattformen berechnet werden. highlight-engine.js sieht durch
						data-hl-flatten-Wrapper hindurch (ihre Kinder zählen als direkte Kinder von
						.article-body) und überspringt data-hl-exclude-Teilbäume komplett, sodass
						der XPath eines Highlights weiterhin so auflöst, als hätte dieser Split nie
						stattgefunden. -->
					<!-- eslint-disable-next-line vue/no-v-html -->
					<div v-if="heroAndRestContent.heroHtml && !mediaState.playable" data-hl-flatten v-html="heroAndRestContent.heroHtml" />

					<MediaPlayer
						data-hl-exclude
						:article-id="article.id"
						:content="processedContent"
						:category="article.category"
						:poster-url="heroAndRestContent.heroImageUrl"
						:caption="heroAndRestContent.heroCaption"
						hero
						:position-sync="mediaPositionSync"
						@state-change="mediaState = $event" />

					<!-- PDF-Artikel: nur die URL ist gespeichert (Marker .merlin-pdf im Content, per
						CSS ausgeblendet). Die Vorschau lädt die PDF über den Durchreich-Endpunkt
						des Servers (pdfProxyUrl); scheitert das, zeigt PdfViewer die PdfCard. -->
					<PdfViewer v-if="article.category === 'PDF'"
						data-hl-exclude
						:src="pdfProxyUrl"
						:source-url="article.url" />

					<!-- eslint-disable-next-line vue/no-v-html -->
					<div data-hl-flatten v-html="heroAndRestContent.restHtml" />
				</div>

				<!-- Article footer -->
				<footer class="article-footer">
					<p v-if="footerByline" class="article-footer-byline">
						– {{ footerByline }}
					</p>
					<div class="next-article-divider" />
				</footer>
			</article>
		</div>

		<ShareLinkDialog
			v-if="shareLinkDialogOpen"
			:article-id="article.id"
			@close="onShareDialogClosed" />

		<ReminderDialog
			v-if="reminderDialogOpen"
			:article-id="article.id"
			@close="reminderDialogOpen = false" />

		<CommentPanel
			v-if="commentsOpen && commentSession"
			:session="commentSession"
			:client="commentClient"
			mode="owner"
			:sheet="isMobile"
			:focused-highlight-id="commentFocus"
			:pending-anchor="commentAnchor"
			:highlight-order="highlightOrder"
			@close="closeComments"
			@unfocus="commentFocus = null; commentAnchor = null"
			@anchored="onCommentAnchored"
			@focus-highlight="focusHighlight" />
	</div>
</template>

<script>
import { mapState, mapActions } from 'vuex'
import { appUrl, http, showError, showSuccess } from '../platform/index.js'
import { sendArticleReport } from '../reports.js'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import ArrowLeft from 'vue-material-design-icons/ArrowLeft.vue'
import WeatherNight from 'vue-material-design-icons/WeatherNight.vue'
import WhiteBalanceSunny from 'vue-material-design-icons/WhiteBalanceSunny.vue'
import FormatFontSizeIncrease from 'vue-material-design-icons/FormatFontSizeIncrease.vue'
import Download from 'vue-material-design-icons/Download.vue'
import Printer from 'vue-material-design-icons/Printer.vue'
import { printArticle } from '../print.js'
import '../print.css'
import ShareVariant from 'vue-material-design-icons/ShareVariant.vue'
import LinkVariant from 'vue-material-design-icons/LinkVariant.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import Email from 'vue-material-design-icons/Email.vue'
import Butterfly from 'vue-material-design-icons/Butterfly.vue'
import Mastodon from 'vue-material-design-icons/Mastodon.vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import ArchiveArrowDown from 'vue-material-design-icons/ArchiveArrowDown.vue'
import Star from 'vue-material-design-icons/Star.vue'
import StarOutline from 'vue-material-design-icons/StarOutline.vue'
import Tag from 'vue-material-design-icons/Tag.vue'
import Pencil from 'vue-material-design-icons/Pencil.vue'
import { promptRenameFile } from '../file-rename.js'
import { flattenTree, tagPath } from '../tag-tree'
import Check from 'vue-material-design-icons/Check.vue'
import Account from 'vue-material-design-icons/Account.vue'
import Calendar from 'vue-material-design-icons/Calendar.vue'
import CalendarPlus from 'vue-material-design-icons/CalendarPlus.vue'
import Clock from 'vue-material-design-icons/Clock.vue'
import Lock from 'vue-material-design-icons/Lock.vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'
import Archive from 'vue-material-design-icons/Archive.vue'
import AlertCircleOutline from 'vue-material-design-icons/AlertCircleOutline.vue'
import * as articlesAPI from '../api/articles'
import * as highlightsAPI from '../api/highlights'
import { markRaw } from 'vue'
import { ownerCommentsClient } from '../api/comments'
import { createCommentSession } from '../comment-session'
import { HighlightEngine } from '../highlight-engine'
import ShareLinkDialog from './ShareLinkDialog.vue'
import ReminderDialog from './ReminderDialog.vue'
import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import CommentPanel from './CommentPanel.vue'
import CommentTextOutline from 'vue-material-design-icons/CommentTextOutline.vue'
import MediaPlayer from './MediaPlayer.vue'
import { createPositionSync } from '../media-position.js'
import { hideBrokenSupportBoxIcons, insertSupportBox } from '../support-box'
import { geniosSearchUrl, selectedGeniosLibraries } from '../genios'
import GeniosButton from './GeniosButton.vue'
import { appendAuthorBoxes, authorBoxEntries, hideBrokenAuthorPhotos } from '../author-box'
import { mountInlineMedia, unmountInlineMedia } from '../inline-media'
import { splitHeroContent } from '../hero-content'
import PdfViewer from './PdfViewer.vue'
import VolumeHigh from 'vue-material-design-icons/VolumeHigh.vue'
import { startReading, stopReading, ttsState } from '../tts-player.js'

const TAG_COLORS = ['#ef4444', '#f97316', '#eab308', '#22c55e', '#06b6d4', '#3b82f6', '#8b5cf6', '#ec4899']

// Numerische Schriftgrößen-Stufen (identisch mit iOS AppearanceSheet).
// Legacy-Strings ('small' etc.) werden beim Laden migriert.
const FONT_SIZE_STEPS = [13, 15, 17, 19, 21, 24]
const FONT_SIZE_DEFAULT = 17

// Konvertiert einen Einstellungswert (numerisch oder alter String-Key) in eine Zahl.
function parseFontSize(val) {
	const n = parseInt(val, 10)
	if (!isNaN(n)) return n
	// Rückwärtskompatibilität für alte String-Werte
	const legacyMap = { small: 15, medium: 17, large: 20, 'x-large': 24 }
	return legacyMap[val] || FONT_SIZE_DEFAULT
}

const FONT_FAMILIES = {
	default:    "'Lora', Georgia, serif",
	serif:      "Georgia, 'Times New Roman', 'Palatino Linotype', serif",
	'sans-serif': "-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif",
	monospace:  "'Courier New', Courier, 'Lucida Console', monospace",
}

export default {
	name: 'ArticleReader',

	components: {
		VolumeHigh,
		GeniosButton,
		NcButton,
		NcNoteCard,
		ArrowLeft,
		WeatherNight,
		WhiteBalanceSunny,
		FormatFontSizeIncrease,
		Download,
		Printer,
		ShareVariant,
		LinkVariant,
		ShareLinkDialog,
		ReminderDialog,
		BellOutline,
		CommentPanel,
		CommentTextOutline,
		MediaPlayer,
		PdfViewer,
		ContentCopy,
		Email,
		Butterfly,
		Mastodon,
		Delete,
		DotsHorizontal,
		ArchiveArrowDown,
		Star,
		StarOutline,
		Tag,
		Pencil,
		Check,
		Account,
		Calendar,
		CalendarPlus,
		Clock,
		Lock,
		OpenInNew,
		Archive,
		AlertCircleOutline,
	},

	emits: ['close', 'delete-article', 'open-settings'],

	props: {
		article: {
			type: Object,
			required: true,
		},
	},

	data() {
		return {
			// Daten der Support-Infobox (Abo-/Spendenlink), null = keine Box
			supportBox: null,
			// Einzige Quelle der Wahrheit für das Erscheinungsbild dieser Reader-Instanz;
			// 'dark'/'sepia' sind explizite Nutzerwahlen, 'auto' wird in mounted() einmalig
			// anhand des OS-Farbschemas zu 'light'/'dark' aufgelöst (Sepia hängt nicht am OS).
			themeMode: 'light',
			fontSize: FONT_SIZE_DEFAULT,
			shareMenuOpen: false,
			shareMenuStyle: {},
			shareLinkDialogOpen: false,
			reminderDialogOpen: false,
			hasNativeShare: typeof navigator !== 'undefined' && !!navigator.share,
			// Zustand des MediaPlayers: playable = Quelle geladen (blendet dann
			// den redundanten Fallback-Link/Marker aus, siehe .merlin-media
			// weiter unten), kind = 'video'/'audio' (Video ersetzt das Hero-Bild).
			mediaState: { playable: false, kind: null },
			isMobile: false,
			showBottomBar: true,
			_lastScrollTop: 0,
			mobileMoreOpen: false,
			reportDialog: {
				visible: false,
				comment: '',
				sending: false,
			},
			moreMenuOpen: false,
			tagMenuOpen: false,
			dockAnchoredMenuStyle: {},
			newTagName: '',
			newTagColor: TAG_COLORS[5], // blue default
			newTagParentId: null, // parent of a new tag; null = top level
			tagColors: TAG_COLORS,
			scrollPct: 0,
			_scrollTimer: null,
			_highlightEngine: null,
			// Kommentare (createCommentSession): Threads + Markierungen, live per Push-Kanal
			commentSession: null,
			commentClient: null,
			commentsOpen: false,
			// Thread-Ansicht einer Markierung, null = alle Kommentare
			commentFocus: null,
			/** Ausgewählte, noch nicht gespeicherte Kommentar-Stelle */
			commentAnchor: null,
			highlightOrder: [],
		}
	},

	computed: {
		// PDF-Artikel haben keinen Text zum Vorlesen, solange noch extrahiert wird auch nicht.
		canReadAloud() {
			return this.article.category !== 'PDF' && !this.article.isProcessing
		},

		isReadingAloud() {
			return ttsState.status !== null && ttsState.article?.id === this.article.id
		},

		// Wiedergabeposition des Aufmacher-Mediums, geräteübergreifend wie die
		// Leseposition (und wie diese per saveProgress abschaltbar).
		mediaPositionSync() {
			return this.settings.saveProgress ? createPositionSync(this.article) : null
		},

		commentCount() {
			const threads = this.commentSession?.state.threads || []
			return threads.reduce((sum, thread) => sum + (thread.deleted ? 0 : 1)
				+ thread.replies.filter(r => !r.deleted).length, 0)
		},

		// Medium für die Dachzeile über der Überschrift (z.B. "taz.de").
		kickerSite() {
			return (this.article.siteName || this.articleDomain || '').trim()
		},

		// Dachzeile in der Akzentfarbe des Nutzers (wie Dock und Fortschrittsbalken).
		kickerStyle() {
			return { color: this.settings.accentColor || '#FF3B30' }
		},

		// "Autor, Medium" am Artikelende (z.B. "Max Muster, taz.de"). Entfällt,
		// wenn Autorenboxen (author-box.js) Autor und Profil-Link schon zeigen.
		footerByline() {
			if (authorBoxEntries(this.article?.authors).length > 0) return ''
			return [this.article.author, this.article.siteName || this.articleDomain]
				.map((v) => (v || '').trim())
				.filter(Boolean)
				.join(', ')
		},

		/** Durchreich-Endpunkt für die PDF eines PDF-Artikels (siehe PdfProxyService). */
		pdfProxyUrl() {
			return appUrl(`/api/articles/${this.article.id}/pdf`)
		},

		...mapState(['settings', 'tags', 'loginCapableDomains', 'activeLoginDomains', 'geniosLibraries']),

		hasPaywallNotice() {
			return !this.article.unsupportedSiteDomain && !!(this.article.requiresLoginDomain || this.article.isPaywalled)
		},

		// Ein Such-Link je Genios-Adresse der angehakten Bibliotheken (genios.js),
		// nur für Artikel hinter einer Paywall: der Button steht in deren Hinweis.
		geniosLinks() {
			if (!this.hasPaywallNotice || !this.activeLoginDomains || this.article.isProcessing || this.article.fileId) return []
			const links = []
			for (const library of selectedGeniosLibraries(this.settings?.geniosLibraries, this.geniosLibraries)) {
				const url = geniosSearchUrl(this.article, this.activeLoginDomains, library.host)
				if (url && !links.some(link => link.url === url)) links.push({ name: library.name, url })
			}
			return links
		},

		isArchivedFromStore() {
			const stored = this.$store.state.articles.find(a => a.id === this.article.id)
			return stored ? !!stored.isArchived : !!this.article.isArchived
		},

		isFavoriteFromStore() {
			const stored = this.$store.state.articles.find(a => a.id === this.article.id)
			return stored ? !!stored.isFavorite : !!this.article.isFavorite
		},

		articleTagsFromStore() {
			const stored = this.$store.state.articles.find(a => a.id === this.article.id)
			return stored ? (stored.tags || []) : (this.article.tags || [])
		},

		allTags() {
			return this.$store.state.tags || []
		},

		// All tags in tree order with depth, for the indented picker.
		tagRows() {
			return flattenTree(this.allTags)
		},

		// Normalisierte Domain aus article.url (Kleinschreibung, ohne "www.") -
		// article trägt für isPaywalled-Artikel (anders als requiresLoginDomain)
		// keine eigene domain-Property, siehe Article::jsonSerialize(). Gleiche
		// Normalisierung wie ContentFilterRepository::normalizeUrlDomain().
		articleDomain() {
			try {
				return new URL(this.article.url).hostname.toLowerCase().replace(/^www\./, '')
			} catch {
				return null
			}
		},

		// Ob die aktuelle Content-Filter-Datei für diese Domain eine
		// <login>-Sektion hat (siehe tagesspiegel.de.xml) - nur dann macht der
		// "Abodaten hinterlegen"-Button im isPaywalled-Hinweis Sinn. Bewusst
		// unabhängig vom (ggf. veralteten) isPaywalled-Flag des Artikels selbst:
		// ein Filter kann nachträglich Login-Unterstützung bekommen, nachdem der
		// Artikel schon gespeichert wurde. Wildcard-Einträge ("_.basis.tld", siehe
		// ContentFilterRepository::domainMatchesFilterKey) werden wie serverseitig
		// als echte Subdomain der Basis behandelt, nicht die nackte Basis selbst.
		canStoreSubscriptionLogin() {
			const domain = this.articleDomain
			if (!domain) return false
			return this.loginCapableDomains.some(filterDomain => {
				if (filterDomain === domain) return true
				if (filterDomain.startsWith('_.')) {
					const base = filterDomain.slice(2)
					return domain !== base && domain.endsWith('.' + base)
				}
				return false
			})
		},

		isDarkMode() {
			return this.themeMode === 'dark'
		},

		isSepia() {
			return this.themeMode === 'sepia'
		},

		readerClasses() {
			return {
				'dark-mode': this.isDarkMode,
				'sepia-mode': this.isSepia,
			}
		},

		// archive.ph-Link wie in iOS: Schema entfernen und URL anhängen.
		// Nur für http(s)-URLs, damit kein fremdes Schema durchgereicht wird.
		archiveUrl() {
			const safe = this.safeArticleUrl
			if (!safe) return ''
			return 'https://archive.ph/' + safe.replace(/^https?:\/\//i, '')
		},

		// Hinweis im Melde-Dialog, wenn Meldungen als öffentliches GitHub-Issue rausgehen.
		reportsForwarded() {
			return this.$store.state.settings?.reportsForwarded !== false
		},

		// Sichere Variante der Artikel-URL für das href-Attribut: nur http(s)
		// zulassen, damit ein bösartiges javascript:-Schema (z. B. bei fehl-
		// geschlagener Extraktion in article.url verblieben) nicht per Klick
		// ausgeführt werden kann. Vue sanitisiert v-bind:href NICHT.
		safeArticleUrl() {
			return this.sanitizeHref(this.article?.url)
		},

		// Autoren mit eigenem Profil-Link (Co-Autoren einzeln), nur absolute
		// http(s)-URLs. null, wenn keiner einen Link hat - dann greift die
		// einfache Darstellung über author/authorUrl.
		authorLinks() {
			const list = Array.isArray(this.article?.authors) ? this.article.authors : []
			const entries = list
				.filter(a => a && typeof a.name === 'string' && a.name !== '')
				.map(a => ({
					name: a.name,
					url: typeof a.url === 'string' && /^https?:\/\//i.test(a.url.trim()) ? a.url.trim() : null,
				}))
			return entries.length > 1 && entries.some(a => a.url) ? entries : null
		},

		// Link zum Autorenprofil der Quelle, nur absolute http(s)-URLs.
		safeAuthorUrl() {
			const url = this.article?.authorUrl
			return typeof url === 'string' && /^https?:\/\//i.test(url.trim()) ? url.trim() : null
		},

		articleStyles() {
			return {
				fontSize:   this.fontSize + 'px',
				fontFamily: FONT_FAMILIES[this.settings.fontFamily] || FONT_FAMILIES.default,
				maxWidth:   '800px',
				lineHeight: this.settings.lineHeight || '1.6',
				margin:     '0 auto',
				// Zitate (blockquote) in der Akzentfarbe wie in der iOS-App
				'--merlin-accent': this.settings.accentColor || '#FF3B30',
			}
		},

		showProgressBar() {
			// progressEdge ersetzt showProgress: alles außer 'off' zeigt den Balken
			return this.settings.progressEdge !== 'off'
		},

		// Position + Farbe analog zu progressBar(in:) in ArticleReaderView.swift (iOS):
		// links/rechts wachsen vertikal von oben, oben/unten wachsen horizontal von links.
		// Dock background follows the user's chosen accent color (same source as the progress bar).
		// Icon-/Overlay-Farben werden je nach Helligkeit der Akzentfarbe umgeschaltet (siehe
		// contrastColor), sonst verschwinden z. B. weiße Icons auf hellem Gelb komplett.
		dockStyle() {
			const accent = this.settings.accentColor || '#FF3B30'
			const fg = this.contrastColor(accent)
			const isLightFg = fg === '#1d1d1f'
			return {
				background: accent,
				'--dock-fg': fg,
				'--dock-overlay': isLightFg ? 'rgba(0, 0, 0, 0.12)' : 'rgba(255, 255, 255, 0.18)',
				'--dock-overlay-active': isLightFg ? 'rgba(0, 0, 0, 0.20)' : 'rgba(255, 255, 255, 0.28)',
				'--dock-divider': isLightFg ? 'rgba(0, 0, 0, 0.20)' : 'rgba(255, 255, 255, 0.25)',
			}
		},

		progressBarStyle() {
			const color = this.settings.accentColor || '#FF3B30'
			const pct = this.scrollPct + '%'
			const THICKNESS = '4px'
			switch (this.settings.progressEdge) {
			case 'left':
				return { left: 0, top: 0, width: THICKNESS, height: pct, background: color }
			case 'right':
				return { right: 0, top: 0, width: THICKNESS, height: pct, background: color }
			case 'top':
				return { top: 0, left: 0, height: THICKNESS, width: pct, background: color }
			case 'bottom':
			default:
				return { bottom: 0, left: 0, height: THICKNESS, width: pct, background: color }
			}
		},

		processedContent() {
			return this.article.content || ''
		},

		// Hero/Rest-Split (siehe hero-content.js), damit der MediaPlayer
		// zwischen Hero-Bild und Rest platziert werden kann.
		// Support-Infobox (Abo-/Spendenlink) zwischen zwei Absätzen des Rest-HTML,
		// siehe support-box.js. Der Hero-Split darüber bleibt unverändert.
		// Autorenboxen (Foto/Bio, siehe author-box.js) am Ende des Rest-HTML.
		heroAndRestContent() {
			const base = this.baseHeroAndRestContent
			let restHtml = base.restHtml
			if (this.supportBox) {
				restHtml = insertSupportBox(restHtml, this.supportBox, this.article.id, this.t)
			}
			restHtml = appendAuthorBoxes(restHtml, this.article.authors, this.settings.accentColor, this.t)
			return restHtml === base.restHtml ? base : { ...base, restHtml }
		},

		baseHeroAndRestContent() {
			return splitHeroContent(this.processedContent)
		},
	},

	watch: {
		// Keep local fontSize in sync when the user changes it in the Settings panel
		'settings.fontSize'(val) {
			this.fontSize = parseFontSize(val)
		},

		'article.id'() {
			this.loadSupportBox()
			this.$nextTick(() => {
				this._restoreScrollPosition()
				this._initHighlights()
				this._addImageErrorHandlers()
				this._executeEmbedScripts()
				this._mountInlineMedia()
			})
		},
	},

	mounted() {
		this.loadSupportBox()
		this.themeMode = this.resolveThemeMode(this.settings.theme)
		this.fontSize = parseFontSize(this.settings.fontSize)
		this._checkMobile = () => {
			this.isMobile = window.innerWidth <= 768
			// Re-anchor any open dropdown on resize — they're positioned in JS via
			// getBoundingClientRect() at open time, so without this a resize with a
			// menu open leaves it hanging at its old (now wrong) coordinates.
			if (this.shareMenuOpen && !this.isMobile) {
				this.shareMenuStyle = this._computeShareMenuStyle()
			}
			if (!this.isMobile && (this.moreMenuOpen || this.tagMenuOpen)) {
				this.dockAnchoredMenuStyle = this._computeDockAnchoredMenuStyle()
			}
		}
		this._checkMobile()
		window.addEventListener('resize', this._checkMobile)
		this._onKeydown = (event) => {
			if (event.key !== 'Escape') return
			this.shareMenuOpen = false
			this.moreMenuOpen = false
			this.tagMenuOpen = false
			this.mobileMoreOpen = false
		}
		window.addEventListener('keydown', this._onKeydown)
		this.$nextTick(() => {
			this._restoreScrollPosition()
			this._initHighlights()
			this._addImageErrorHandlers()
			this._executeEmbedScripts()
			this._mountInlineMedia()
			if (this.$refs.readerContent) {
				this._onScroll = this._handleScroll.bind(this)
				this.$refs.readerContent.addEventListener('scroll', this._onScroll, { passive: true })
			}
		})
	},

	// Der Content (v-html) wird bei jeder Änderung komplett ersetzt, z. B.
	// wenn die Support-Box nachlädt - Inline-Player danach neu anhängen.
	updated() {
		this._mountInlineMedia()
	},

	beforeUnmount() {
		unmountInlineMedia(this._inlinePlayers ??= new Set())
		window.removeEventListener('resize', this._checkMobile)
		window.removeEventListener('keydown', this._onKeydown)
		if (this._onScroll && this.$refs.readerContent) {
			this.$refs.readerContent.removeEventListener('scroll', this._onScroll)
		}
		clearTimeout(this._scrollTimer)

		// Endgültigen Fortschritt sofort schreiben (statt auf den Debounce-Timer zu warten)
		// und die Karten-Ansicht benachrichtigen, damit der Balken ohne Reload erscheint
		// (entspricht .articleProgressDidUpdate in den Mobile-Apps). Schreibt lokal UND
		// pusht zum Server für die geräteübergreifende Sync.
		if (this.settings.saveProgress) {
			this._persistProgress(this.scrollPct / 100)
		}
		window.dispatchEvent(new CustomEvent('merlin-progress-updated', { detail: { articleId: this.article.id } }))
		if (this._highlightEngine) {
			this._highlightEngine.destroy()
			this._highlightEngine = null
		}
		this.commentSession?.stop()
	},

	methods: {
		print() {
			printArticle(this.$refs.readerContent)
		},

		toggleReadAloud() {
			if (this.isReadingAloud) stopReading()
			else startReading(this.article)
		},

		// Datei-Einträge aus „Merlin Dateien“: Datei und Titel umbenennen.
		renameFile() {
			promptRenameFile(this.$store, this.article)
		},

		// supportBox (Abo-/Spendenlink der Quelle, null bei aktivem Login dort) steht
		// nur in der Einzelabruf-Antwort, nicht in der Artikelliste, mit der der
		// Reader geöffnet wird - deshalb hier nachladen.
		async loadSupportBox() {
			const id = this.article.id
			this.supportBox = null
			try {
				const full = await articlesAPI.getArticle(id)
				if (this.article.id === id) {
					this.supportBox = full.supportBox || null
				}
			} catch (e) {
				// Box ist optional - ohne sie einfach weiterlesen.
			}
		},

		...mapActions(['toggleArchive', 'toggleFavorite', 'addTag', 'addTagToArticle', 'removeTagFromArticle', 'updateSettings']),

		async toggleFavoriteStatus() {
			try {
				await this.toggleFavorite(this.article.id)
			} catch (error) {
				console.error('Failed to toggle favorite:', error)
			}
		},

		tagPath,

		articleHasTag(tag) {
			return this.articleTagsFromStore.some(t => t.id === tag.id)
		},

		async handleTagToggle(tag) {
			try {
				if (this.articleHasTag(tag)) {
					await this.removeTagFromArticle({ articleId: this.article.id, tagId: tag.id })
				} else {
					await this.addTagToArticle({ articleId: this.article.id, tagId: tag.id })
				}
			} catch (error) {
				console.error('Failed to toggle tag:', error)
			}
		},

		async createAndAssignTag() {
			const name = this.newTagName.trim()
			if (!name) return
			try {
				const tag = await this.addTag({ name, color: this.newTagColor, parentId: this.newTagParentId })
				await this.addTagToArticle({ articleId: this.article.id, tagId: tag.id })
				this.newTagName = ''
			} catch (error) {
				console.error('Failed to create tag:', error)
			}
		},

		// Opens the tag picker; on desktop it shares the dock anchor with the "More"
		// menu, so its position is computed the same way (see _computeDockAnchoredMenuStyle).
		openTagMenu() {
			if (!this.isMobile) {
				this.dockAnchoredMenuStyle = this._computeDockAnchoredMenuStyle()
			}
			this.tagMenuOpen = true
		},

		toggleMoreMenu() {
			if (!this.moreMenuOpen) {
				this.dockAnchoredMenuStyle = this._computeDockAnchoredMenuStyle()
			}
			this.moreMenuOpen = !this.moreMenuOpen
		},

		// Anchors the "More"/"Manage tags" dropdowns above the actual dock element
		// (via its measured rect) instead of relying on `left: 50%` in CSS, which
		// centers on the viewport rather than the article column the dock sits over.
		_computeDockAnchoredMenuStyle() {
			const dock = this.$refs.dockRef
			if (!dock) return {}
			const rect = dock.getBoundingClientRect()
			const menuWidth = 190
			const left = Math.min(Math.max(8, rect.left + rect.width / 2 - menuWidth / 2), window.innerWidth - menuWidth - 8)
			return {
				bottom: (window.innerHeight - rect.top + 8) + 'px',
				top: 'auto',
				left: left + 'px',
			}
		},

		// 'auto' (System) zu 'light'/'dark' auflösen; 'dark'/'sepia' bleiben explizit,
		// da Sepia keine OS-Gegenentsprechung hat.
		resolveThemeMode(theme) {
			if (theme === 'dark' || theme === 'sepia') return theme
			if (theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches) return 'dark'
			return 'light'
		},

		toggleDarkMode() {
			// Schneller Umschalter im Dock: pendelt nur zwischen hell/dunkel (auch aus Sepia
			// heraus) — für Sepia gibt es die Auswahl über die Settings-Seite.
			this.themeMode = this.isDarkMode ? 'light' : 'dark'
			// Persistieren, sonst gilt der Toggle nur für diese Komponenten-Instanz:
			// mounted() liest beim nächsten Artikel wieder settings.theme und der
			// Hintergrund-Poll würde den lokalen Store mit dem Server-Wert überschreiben.
			// Explizit 'dark'/'light' statt 'auto', damit die Wahl eindeutig ist.
			this.updateSettings({
				...this.settings,
				theme: this.themeMode,
			}).catch(() => {}) // Fehler wird bereits in der Store-Action geloggt
		},

		// Mobile: rotiert durch alle Schriftgrößen in einer Schaltfläche
		cycleFontSize() {
			const idx = FONT_SIZE_STEPS.findIndex(s => s >= this.fontSize)
			this.fontSize = FONT_SIZE_STEPS[(idx + 1) % FONT_SIZE_STEPS.length]
		},

		async archiveAndClose() {
			try {
				if (!this.isArchivedFromStore) {
					await this.toggleArchive(this.article.id)
				}
				this.$emit('close')
			} catch (error) {
				console.error('Failed to archive article:', error)
				this.$emit('close')
			}
		},

		toggleShareMenu() {
			if (!this.shareMenuOpen) {
				this.shareMenuStyle = this._computeShareMenuStyle()
			}
			this.shareMenuOpen = !this.shareMenuOpen
		},

		// Desktop: anchor the menu above the dock, centered on the share button
		// (the dock sits at the bottom of the screen, so menus open upward).
		// Also re-run on resize (see _checkMobile) so an open menu doesn't drift
		// away from its anchor when the window is resized.
		_computeShareMenuStyle() {
			const btn = this.isMobile ? null : this.$refs.shareWrapperRef
			if (!btn) return {}
			const rect = btn.getBoundingClientRect()
			const menuWidth = 190
			const left = Math.min(Math.max(8, rect.left + rect.width / 2 - menuWidth / 2), window.innerWidth - menuWidth - 8)
			return {
				bottom: (window.innerHeight - rect.top + 8) + 'px',
				top: 'auto',
				left: left + 'px',
			}
		},

		async nativeShare() {
			try {
				await navigator.share({
					title: this.article.title,
					url: this.article.url,
				})
			} catch (error) {
				// User cancelled or share failed — no error shown
			}
		},

		async copyLink() {
			try {
				await navigator.clipboard.writeText(this.article.url)
				showSuccess(this.t('merlin', 'Link copied to clipboard'))
			} catch {
				const el = document.createElement('textarea')
				el.value = this.article.url
				document.body.appendChild(el)
				el.select()
				document.execCommand('copy')
				document.body.removeChild(el)
				showSuccess(this.t('merlin', 'Link copied to clipboard'))
			}
		},

		shareByEmail() {
			const subject = encodeURIComponent(this.article.title || '')
			const body = encodeURIComponent(this.article.url)
			window.open(`mailto:?subject=${subject}&body=${body}`)
		},

		shareToBluesky() {
			const text = encodeURIComponent(`${this.article.title}\n${this.article.url}`)
			window.open(`https://bsky.app/intent/compose?text=${text}`, '_blank')
		},

		shareToMastodon() {
			let instance = localStorage.getItem('merlin_mastodon_instance')
			if (!instance) {
				instance = window.prompt(
					this.t('merlin', 'Your Mastodon instance (e.g. mastodon.social):'),
					'mastodon.social',
				)
				if (!instance) return
				instance = instance.replace(/^https?:\/\//, '').replace(/\/$/, '')
				localStorage.setItem('merlin_mastodon_instance', instance)
			}
			const text = encodeURIComponent(`${this.article.title}\n${this.article.url}`)
			window.open(`https://${instance}/share?text=${text}`, '_blank')
		},

		openViaArchive() {
			if (!this.archiveUrl) return
			window.open(this.archiveUrl, '_blank', 'noopener,noreferrer')
		},

		openReportDialog() {
			this.reportDialog.comment = ''
			this.reportDialog.sending = false
			this.reportDialog.visible = true
		},

		cancelReport() {
			this.reportDialog.visible = false
			this.reportDialog.comment = ''
		},

		async submitReport() {
			this.reportDialog.sending = true
			try {
				await sendArticleReport(this.article.url, this.reportDialog.comment.trim())
				showSuccess(this.t('merlin', 'Article reported'))
				this.reportDialog.visible = false
			} catch (err) {
				console.error('Failed to report article:', err)
				showError(this.t('merlin', 'Could not send report — please try again.'))
			} finally {
				this.reportDialog.sending = false
			}
		},

		confirmDelete() {
			if (confirm(this.t('merlin', 'Are you sure you want to delete this article?'))) {
				this.$emit('delete-article', this.article.id)
			}
		},

		async exportHtml() {
			try {
				await articlesAPI.exportHtml(this.article.id)
				showSuccess(this.t('merlin', 'HTML exported successfully'))
			} catch (error) {
				showError(this.t('merlin', 'Failed to export HTML'))
			}
		},

		// ── Scroll progress ────────────────────────────────────────────────

		_handleScroll() {
			const el = this.$refs.readerContent
			if (!el) return
			const max = el.scrollHeight - el.clientHeight
			this.scrollPct = max > 0 ? (el.scrollTop / max) * 100 : 0
			this._updateBottomBarVisibility(el.scrollTop, max)

			if (this.settings.saveProgress) {
				clearTimeout(this._scrollTimer)
				this._scrollTimer = setTimeout(() => {
					this._persistProgress(this.scrollPct / 100)
				}, 500)
			}
		},

		// Speichert den Fortschritt als Fraktion (0–1) lokal UND synchronisiert ihn
		// geräteübergreifend zum Server. Gespeichert wird bewusst die Fraktion, nicht
		// der Pixel-Offset (Pixel variieren mit Erscheinungsbild/Gerät). Der lokale
		// Zeitstempel treibt die Last-Write-Wins-Auflösung in _restoreScrollPosition.
		_persistProgress(fraction) {
			const clamped = Math.min(Math.max(fraction, 0), 1)
			const now = Date.now()
			localStorage.setItem(`merlin_pct_${this.article.id}`, String(clamped))
			localStorage.setItem(`merlin_pcts_${this.article.id}`, String(now))
			// Fire-and-forget: bei Server-Fehler bleibt der lokale Wert erhalten.
			articlesAPI.updateProgress(this.article.id, clamped, now).catch(() => {})
		},

		_restoreScrollPosition() {
			const el = this.$refs.readerContent
			if (!el) return

			if (this.settings.resumeOnOpen) {
				// Last-Write-Wins: lokaler vs. Server-Wert, der neuere Zeitstempel gewinnt.
				const localPct = parseFloat(localStorage.getItem(`merlin_pct_${this.article.id}`)) || 0
				const localTs = parseInt(localStorage.getItem(`merlin_pcts_${this.article.id}`), 10) || 0
				const serverPct = this.article.scrollProgress || 0
				const serverTs = this.article.scrollUpdatedAt || 0
				const fraction = serverTs > localTs ? serverPct : localPct
				// Aus der Fraktion gegen die *aktuelle* Inhaltshöhe einen Pixel-Offset
				// berechnen – so passt sich die Position dem aktuellen Erscheinungsbild an.
				const max = el.scrollHeight - el.clientHeight
				el.scrollTop = max > 0 ? fraction * max : 0
			} else {
				el.scrollTop = 0
			}

			const max = el.scrollHeight - el.clientHeight
			this.scrollPct = max > 0 ? (el.scrollTop / max) * 100 : 0
			// Bar beim Öffnen/Reset immer sichtbar starten und den Referenzpunkt
			// für die Scrollrichtungs-Erkennung neu setzen.
			this._lastScrollTop = el.scrollTop
			this.showBottomBar = true
		},

		// Blendet die mobile Bottom-Toolbar beim Runterscrollen aus und beim
		// Hochscrollen bzw. am Artikelende wieder ein — exakt das Verhalten aus
		// ArticleReaderView.swift (onScrollGeometryChange-Handler, iOS).
		_updateBottomBarVisibility(newOffset, scrollable) {
			const delta = newOffset - this._lastScrollTop
			// Innerhalb von 160px vom Ende gilt der Artikel als "fast fertig gelesen".
			const isNearBottom = scrollable > 0 ? (scrollable - newOffset < 160) : true

			if (Math.abs(delta) > 4) {
				const scrollingDown = delta > 0 && newOffset > 40
				const next = !(scrollingDown && !isNearBottom)
				// Menüs, die an der Toolbar verankert sind, beim Ausblenden mitschließen –
				// sonst hängen sie ohne ihren Anker in der Luft.
				if (this.showBottomBar && !next) {
					this.mobileMoreOpen = false
					this.shareMenuOpen = false
					this.tagMenuOpen = false
				}
				this.showBottomBar = next
			}
			this._lastScrollTop = newOffset
		},

		// ── Embed-Widget-Skripte (Instagram/X) ──────────────────────────────

		// v-html setzt den Inhalt über .innerHTML – <script>-Tags, die dabei ins
		// DOM gelangen, werden vom Browser NIE ausgeführt (Standardverhalten,
		// nicht Vue-spezifisch). Der Sanitizer lässt aber genau zwei <script>-Tags
		// durch (isAllowedWidgetScriptSrc() im Backend: Instagrams embed.js,
		// X' widgets.js) – ohne diesen Schritt blieben deren <blockquote>s für
		// immer als reiner Link/Zitat-Fallback stehen, statt zum Post/Reel zu
		// werden. Jedes gefundene <script> wird deshalb durch eine neu erzeugte
		// Kopie ersetzt; nur DAS bringt den Browser dazu, es auszuführen.
		_executeEmbedScripts() {
			const bodyEl = this.$el?.querySelector('.article-body')
			if (!bodyEl) return
			bodyEl.querySelectorAll('script').forEach(oldScript => {
				const newScript = document.createElement('script')
				for (const attr of oldScript.attributes) {
					newScript.setAttribute(attr.name, attr.value)
				}
				oldScript.replaceWith(newScript)
			})
		},

		// ── Inline-Videos ───────────────────────────────────────────────────

		// Player auf die Vorschaubilder von Videos mitten im Text legen, siehe
		// inline-media.js.
		_mountInlineMedia() {
			mountInlineMedia(this.$el?.querySelector?.('.article-body'), this.$.appContext, this._inlinePlayers ??= new Set(), this._inlinePositionSync())
		},

		// Jeder Player im Text merkt sich seine Stelle unter seiner Medien-URL.
		// Die Player eines Durchgangs teilen sich das Nachladen des Artikels.
		_inlinePositionSync() {
			if (!this.settings.saveProgress) return null
			const article = this.article
			let fresh = null
			return media => createPositionSync(article, media, () => (fresh ??= articlesAPI.getArticle(article.id)))
		},

		// ── Image error placeholders ────────────────────────────────────────

		_addImageErrorHandlers() {
			const bodyEl = this.$el?.querySelector('.article-body')
			if (!bodyEl) return
			// Das Icon der Support-Infobox hat einen eigenen Umgang mit Ladefehlern
			// (einfach entfernen statt "Bild nicht verfügbar"-Platzhalter).
			hideBrokenSupportBoxIcons(bodyEl)
			hideBrokenAuthorPhotos(bodyEl)
			bodyEl.querySelectorAll('img:not(.merlin-support-box__icon):not(.merlin-author-box__photo)').forEach(img => {
				// Already broken (cached failure)
				if (img.complete && img.naturalWidth === 0) {
					this._replaceWithPlaceholder(img)
				} else {
					img.addEventListener('error', () => this._replaceWithPlaceholder(img), { once: true })
				}
			})
		},

		_replaceWithPlaceholder(img) {
			if (!img.parentNode) return
			const ph = document.createElement('div')
			ph.className = 'img-placeholder'

			const icon = document.createElement('span')
			icon.className = 'img-placeholder__icon'
			icon.setAttribute('aria-hidden', 'true')
			ph.appendChild(icon)

			// img.alt stammt aus dem importierten Artikel (angreiferkontrolliert)
			// und ist bereits entity-dekodiert. Über textContent statt innerHTML
			// eingesetzt, damit ein alt-Wert wie "<img onerror=…>" als reiner Text
			// behandelt wird und kein DOM/HTML mehr erzeugt (DOM-XSS-Schutz).
			if (img.alt) {
				const label = document.createElement('span')
				label.className = 'img-placeholder__label'
				label.textContent = img.alt
				ph.appendChild(label)
			}

			img.parentNode.replaceChild(ph, img)
		},

		// Gibt die URL nur zurück, wenn sie ein sicheres Schema trägt (http/https)
		// oder relativ/Anker ist; andernfalls null, damit kein javascript:- oder
		// data:-Schema in ein href/src gelangt.
		sanitizeHref(url) {
			if (typeof url !== 'string') return null
			// Führende Steuerzeichen/Whitespace entfernen (Browser ignorieren sie
			// beim Scheme-Parsing, z. B. "java\tscript:").
			const normalized = url.replace(/[\u0000-\u0020]+/g, '').toLowerCase()
			if (normalized.startsWith('javascript:')
				|| normalized.startsWith('vbscript:')
				|| normalized.startsWith('data:')) {
				return null
			}
			return url
		},

		// ── Highlights ──────────────────────────────────────────────────────

		async _initHighlights() {
			// Tear down previous engine (article switch)
			if (this._highlightEngine) {
				this._highlightEngine.destroy()
				this._highlightEngine = null
			}
			this.commentSession?.stop()
			this.commentSession = null
			this.commentsOpen = false
			this.commentFocus = null
			this.commentAnchor = null

			const bodyEl = this.$el?.querySelector('.article-body')
			if (!bodyEl) return

			const articleId = this.article.id
			const engine = new HighlightEngine(bodyEl, {
				onCreate: async ({ highlightedText, startXpath, startOffset, endXpath, endOffset, pdfPage, pdfRects, color, tempId, comment }) => {
					try {
						// In PDFs: Seite und Rechtecke statt XPaths (pdf-highlights.js).
						const saved = await highlightsAPI.createHighlight(articleId, pdfPage
							? { highlightedText, pdfPage, pdfRects, color }
							: {
								highlightedText,
								startXpath,
								startOffset,
								endXpath,
								endOffset,
								color,
							})
						// Replace the temp DOM id with the real server id
						engine.updateTempId(tempId, saved.id, saved)
						this._updateHighlightOrder()
						if (comment) {
							this.openComments(saved.id)
						}
					} catch (error) {
						engine.removeHighlight(tempId)
						console.error('Failed to save highlight:', error)
					}
				},
				onDelete: async (highlightId) => {
					try {
						await highlightsAPI.deleteHighlight(highlightId)
						await this.commentSession?.refresh()
					} catch (error) {
						console.error('Failed to delete highlight:', error)
					}
				},
				onOpenComments: (highlightId) => this.openComments(highlightId),
				onCommentSelection: (anchor) => this.openNewComment(anchor),
				describe: (highlightId) => {
					const h = this.commentSession?.state.highlights.find(x => x.id === highlightId)
					return h && h.authorType === 'guest' && h.authorName
						? this.t('merlin', 'Highlighted by {name}', { name: h.authorName }, undefined, { escape: false })
						: null
				},
				onCopied: () => showSuccess(this.t('merlin', 'Text copied to clipboard')),
				t: (text) => this.t('merlin', text),
			})
			// markRaw: _highlightEngine steht in data(), ein reaktiver Proxy wäre
			// nicht mehr === engine (Vergleich in onUpdate unten).
			this._highlightEngine = markRaw(engine)

			// Markierungen und Kommentare kommen gemeinsam; neue Gast-Beiträge
			// schiebt der Server per Push-Kanal nach (kein Polling).
			const client = ownerCommentsClient(articleId)
			const session = createCommentSession(client, {
				onUpdate: (state) => {
					if (this._highlightEngine !== engine) return
					engine.setHighlights(state.highlights)
					engine.setCommentCounts(session.countsByHighlight())
					this._updateHighlightOrder()
				},
			})
			this.commentClient = markRaw(client)
			this.commentSession = markRaw(session)
			try {
				await session.refresh()
				session.connect()
			} catch (error) {
				console.error('Failed to load highlights:', error)
			}
		},

		_updateHighlightOrder() {
			const bodyEl = this.$el?.querySelector('.article-body')
			if (!bodyEl) return
			const ids = []
			bodyEl.querySelectorAll('.merlin-highlight').forEach(el => {
				const id = parseInt(el.dataset.highlightId, 10)
				if (!ids.includes(id)) ids.push(id)
			})
			this.highlightOrder = ids
		},

		openComments(highlightId = null) {
			this.commentAnchor = null
			this.commentFocus = highlightId
			this.commentsOpen = true
		},

		/** „Kommentieren“ an einer Auswahl: erst schreiben, dann unterstreichen. */
		openNewComment(anchor) {
			this.commentFocus = null
			this.commentAnchor = anchor
			this.commentsOpen = true
		},

		closeComments() {
			this.commentsOpen = false
			this.commentFocus = null
			this.commentAnchor = null
		},

		onCommentAnchored(highlightId) {
			this.commentAnchor = null
			this.commentFocus = highlightId
		},

		toggleComments() {
			if (this.commentsOpen) {
				this.closeComments()
			} else {
				this.openComments(null)
			}
		},

		focusHighlight(highlightId) {
			this._highlightEngine?.focusHighlight(highlightId)
			this.commentFocus = highlightId
		},

		// Nach Anlegen/Widerrufen eines Links den Push-Kanal neu aufbauen:
		// ohne Link beendet der Server ihn, mit Link kommen Gast-Beiträge an.
		onShareDialogClosed() {
			this.shareLinkDialogOpen = false
			this.reminderDialogOpen = false
			this.commentSession?.reconnect()
		},

		formatDate(dateString) {
			const date = new Date(dateString)
			// Use UTC to check if there is a meaningful time component — avoids
			// timezone-shifted midnight being shown as non-midnight local time.
			const hasTime = date.getUTCHours() !== 0 || date.getUTCMinutes() !== 0
			return new Intl.DateTimeFormat('default', {
				year: '2-digit',
				month: '2-digit',
				day: '2-digit',
				...(hasTime ? { hour: '2-digit', minute: '2-digit' } : {}),
			}).format(date)
		},

		// Wählt schwarzen oder weißen Vordergrund je nach wahrgenommener Helligkeit
		// von `hex` (ITU-R BT.601 Luma). Gebraucht für Dock-Icons und Tag-Chips, deren
		// Hintergrund frei wählbar ist (Akzentfarbe bzw. Tag-Farbe) — ein hart codiertes
		// Weiß wird sonst z. B. bei Gelb (#FFCC00) unsichtbar.
		contrastColor(hex) {
			if (typeof hex !== 'string') return '#fff'
			const normalized = hex.replace('#', '')
			const full = normalized.length === 3
				? normalized.split('').map(c => c + c).join('')
				: normalized
			if (!/^[0-9a-f]{6}$/i.test(full)) return '#fff'
			const r = parseInt(full.substring(0, 2), 16)
			const g = parseInt(full.substring(2, 4), 16)
			const b = parseInt(full.substring(4, 6), 16)
			const luma = (r * 299 + g * 587 + b * 114) / 1000
			return luma > 170 ? '#1d1d1f' : '#fff'
		},
	},
}
</script>

<style scoped src="../article-body.css"></style>

<style scoped>
/* ── Lora: Variable-Font (Regular + Italic) ─────────────────────────── */
@font-face {
	font-family: 'Lora';
	src: url('../../fonts/Lora-VariableFont_wght.ttf') format('truetype');
	font-weight: 100 900;
	font-style: normal;
	font-display: swap;
}

@font-face {
	font-family: 'Lora';
	src: url('../../fonts/Lora-Italic-VariableFont_wght.ttf') format('truetype');
	font-weight: 100 900;
	font-style: italic;
	font-display: swap;
}

.article-reader {
	position: relative;
	height: 100%;
	overflow: hidden;
	background: var(--color-main-background);
	transition: background-color 0.3s ease, color 0.3s ease;
}

.article-reader.dark-mode {
	background: #000000;
	color: #e0e0e0;
}

/* Sepia: warmes Papier-Look, an die Sepia-Swatch-Vorschau in Settings.vue angelehnt. */
.article-reader.sepia-mode {
	background: #f4ecd8;
	color: #5b4636;
}

/* Bottom-center floating dock (replaces the former left/right panels). Background
   is the user's accent color (see dockStyle); icon/overlay colors switch between
   black and white via the --dock-* custom properties set in dockStyle so buttons
   stay visible against light accents (e.g. yellow) too — no separate dark-mode
   override needed like the old panels required. */
.reader-dock {
	position: absolute;
	left: 50%;
	bottom: 24px;
	transform: translateX(-50%);
	z-index: 10;
	display: flex;
	align-items: center;
	gap: 2px;
	border-radius: 999px;
	padding: 6px;
	box-shadow: 0 8px 24px rgba(0, 0, 0, 0.25);
}

.reader-dock :deep(.button-vue) {
	color: var(--dock-fg, #fff) !important;
	background: transparent !important;
	border-color: transparent !important;
}

.reader-dock :deep(.button-vue:hover) {
	background: var(--dock-overlay, rgba(255, 255, 255, 0.18)) !important;
}

.reader-dock :deep(.button-vue:active) {
	background: var(--dock-overlay-active, rgba(255, 255, 255, 0.28)) !important;
}

/* Zähler als Plakette an der Ecke des Knopfs, damit er nicht in dessen
   Hover-/Aktiv-Fläche hineinragt. */
.comment-dock {
	position: relative;
	display: inline-flex;
}

.comment-dock-count {
	position: absolute;
	top: -2px;
	right: -4px;
	min-width: 16px;
	height: 16px;
	padding: 0 4px;
	box-sizing: border-box;
	border-radius: 8px;
	/* Weiß mit dunkler Schrift: lesbar auf jeder Leistenfarbe. */
	background: #fff;
	color: #1c1c1e;
	box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.15);
	font-size: 10px;
	font-weight: 700;
	line-height: 16px;
	text-align: center;
	pointer-events: none;
	font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
}

.dock-divider {
	width: 1px;
	height: 20px;
	background: var(--dock-divider, rgba(255, 255, 255, 0.25));
	margin: 0 4px;
}

/* Scrollable content — bottom padding leaves room for the floating dock (24px
   offset + ~56px pill height) plus breathing room, so the last lines of an
   article never end up hidden behind it. */
.reader-content {
	height: 100%;
	overflow-y: auto;
	padding: 40px 80px 120px;
	box-sizing: border-box;
}

article {
	width: 100%;
	font-family: 'Lora', Georgia, serif;
}

.article-header {
	margin-bottom: 40px;
}

/* Dachzeile nach der Topline der iOS-App: fett, gesperrt, 2px-Linie darunter, in der Akzentfarbe. */
.article-kicker {
	font-size: 13px;
	font-weight: 700;
	letter-spacing: 2px;
	line-height: 1.3;
	padding-bottom: 8px;
	margin: 0 0 18px 0;
	border-bottom: 2px solid currentColor;
	overflow-wrap: anywhere;
}

.article-kicker a {
	color: inherit;
	text-decoration: none;
}

.article-kicker a:hover,
.article-kicker a:focus-visible {
	text-decoration: underline;
}

.article-header h1 {
	font-size: 2.5em;
	font-weight: 700;
	line-height: 1.2;
	margin: 0 0 20px 0;
	color: inherit;
}

.article-excerpt {
	font-weight: 700;
	font-style: italic;
	font-size: 1.15em;
	line-height: 1.5;
	margin: 0 0 20px 0;
	color: var(--color-text-lighter);
}

.article-metadata {
	display: flex;
	flex-wrap: wrap;
	gap: 16px;
	color: #666;
	font-size: 0.9em;
	margin-bottom: 20px;
}

.dark-mode .article-metadata {
	color: #999;
}

.sepia-mode .article-metadata {
	color: #8a7357;
}

.article-metadata span,
.article-metadata a {
	display: flex;
	align-items: center;
	gap: 6px;
}

/* Co-Autoren: Namen als Fließtext, nicht als Flex-Kacheln */
.article-metadata .meta-author__list,
.article-metadata .meta-author__list a {
	display: inline;
}

.meta-author--link {
	color: inherit;
	text-decoration: none;
	cursor: pointer;
}

.meta-author--link:hover {
	text-decoration: underline;
	color: var(--color-primary);
}

.article-unsupported-notice :deep(button) {
	margin-top: 8px;
}

.article-paywall-notice :deep(button),
.article-paywall-notice :deep(a) {
	margin-top: 8px;
}

/* Hinweiskästen im dunklen Reader: die Farben von NcNoteCard und NcButton
   folgen dem Theme der App, nicht dem des Readers, daher hier überschrieben. */
.article-reader.dark-mode :deep(.notecard) {
	--color-main-text: #e8e0d0;
	--color-primary-element-light: #3a3326;
	--color-primary-element-light-hover: #4a4130;
	--color-primary-element-light-text: #f2ead9;
	background-color: #241d0f !important;
	color: var(--color-main-text) !important;
}

.article-reader.dark-mode :deep(.notecard__icon) {
	color: #e0b04a;
}

.article-reader :deep(.notecard a.button-vue) {
	color: var(--color-primary-element-light-text) !important;
}

.article-paywall-notice-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

/* Article footer */
.article-footer {
	margin-top: 60px;
	padding-bottom: 40px;
}

.article-footer-byline {
	margin: 0 0 24px;
	font-size: 0.9em;
	font-style: italic;
	color: var(--color-text-maxcontrast);
}

.next-article-divider {
	height: 1px;
	background: var(--color-border);
	margin-bottom: 16px;
}

@media (max-width: 768px) {
	.reader-content {
		padding: 24px 64px;
	}

	.article-header h1 {
		font-size: 1.8em;
	}
}

/* Favorit-Button — goldenes Icon wenn aktiv */
:deep(.fav-btn--active) {
	color: #f59e0b !important;
	opacity: 1 !important;
}

.more-btn--active :deep(.button-vue) {
	background: var(--dock-overlay, rgba(255, 255, 255, 0.18)) !important;
}

/* Tag-Wrapper (ähnlich wie export-wrapper) */
.tag-wrapper {
	position: relative;
}

.tag-btn--active :deep(.button-vue) {
	background: var(--color-background-hover);
}

/* Tag-Picker Dropdown */
.tag-color-dot {
	width: 10px;
	height: 10px;
	border-radius: 50%;
	flex-shrink: 0;
	display: inline-block;
}

.tag-name {
	flex: 1;
}

.tag-check {
	margin-left: auto;
	color: var(--color-primary, #0082c9) !important;
	opacity: 1 !important;
}

.tag-menu-empty {
	cursor: default;
	color: var(--color-text-lighter);
	font-style: italic;
}

.tag-menu-empty:hover {
	background: transparent !important;
}

/* Tag-Picker auf Mobile: von unten rechts (wie Mehr-Menü) */
.tag-menu--mobile {
	bottom: calc(56px + env(safe-area-inset-bottom, 0px) + 4px) !important;
	right: 8px !important;
	top: auto !important;
	transform-origin: bottom right;
}

/* Teilen-Menü auf Mobile: gleiche Verankerung wie Tag- und Mehr-Menü,
   da der eigene Toolbar-Button entfernt und durch den Mehr-Menü-Eintrag ersetzt wurde */
.share-menu--mobile {
	bottom: calc(56px + env(safe-area-inset-bottom, 0px) + 4px) !important;
	right: 8px !important;
	top: auto !important;
	transform-origin: bottom right;
}

/* Article tags row in reader header */
.article-tags-row {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
	margin-top: 12px;
}

.article-tag-chip {
	display: inline-block;
	padding: 3px 10px;
	border-radius: 12px;
	font-size: 0.82em;
	font-weight: 500;
	color: #fff;
	font-family: var(--font-face, system-ui, sans-serif);
}

/* Export dropdown wrapper */
.export-wrapper {
	position: relative;
}

.export-btn--active :deep(.button-vue) {
	background: var(--color-background-hover);
}

/* Export dropdown backdrop (transparent, closes menu on outside click) */
.export-backdrop {
	position: fixed;
	inset: 0;
	z-index: 9998;
}

/* Export dropdown list */
.export-menu {
	position: fixed;
	z-index: 9999;
	min-width: 190px;
	margin: 0;
	padding: 6px;
	list-style: none;
	background: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #e0e0e0);
	border-radius: 12px;
	box-shadow:
		0 4px 6px -1px rgba(0, 0, 0, 0.10),
		0 10px 20px -3px rgba(0, 0, 0, 0.08);
	transform-origin: top right;
	animation: exportMenuIn 0.12s ease;
}

/* Desktop "More" and "Manage tags" menus: anchored above the dock via the
   dockAnchoredMenuStyle computed in JS (see _computeDockAnchoredMenuStyle),
   which measures the dock's actual position instead of assuming it's
   centered in the viewport. */
.dock-anchored-menu {
	transform-origin: bottom center;
}

@keyframes exportMenuIn {
	from { opacity: 0; transform: scale(0.93); }
	to   { opacity: 1; transform: scale(1); }
}

.export-menu li {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 9px 12px;
	border-radius: 8px;
	cursor: pointer;
	font-size: 0.9em;
	color: var(--color-main-text);
	transition: background 0.1s ease;
	user-select: none;
}

/* Cursor auf allen Kind-Elementen einheitlich halten */
.export-menu li *,
.export-menu li span {
	cursor: pointer;
}

.export-menu li:hover {
	background: var(--color-background-hover);
}

.export-menu li .material-design-icon {
	color: var(--color-primary, #0082c9);
	opacity: 0.8;
	flex-shrink: 0;
}

/* Dropdowns (Teilen/Tags/Export/Mehr) werden via <Teleport to="body"> aus dem
   .article-reader-Baum gerendert — eine Vorfahren-Auswahl wie ".dark-mode .export-menu"
   kann sie deshalb nie erreichen. Stattdessen wird die dark-mode-Klasse direkt am
   <ul> gebunden (siehe Template) und hier ohne Vorfahren-Bezug gestylt. */
.export-menu.dark-mode {
	background: #1e1e1e;
	border-color: #444;
}

.export-menu.dark-mode li {
	color: #e0e0e0;
}

.export-menu.dark-mode li:hover {
	background: #2a2a2a;
}

.export-menu.dark-mode li .material-design-icon {
	color: #9ecbff;
}

/* ── Mobile Bottom Toolbar (≤768px) ─────────────────────────────────── */
.mobile-toolbar {
	display: none; /* standardmäßig versteckt — nur auf Mobile sichtbar */
}

@media (max-width: 768px) {
	/* Desktop-Dock ausblenden */
	.reader-dock {
		display: none !important;
	}

	/* Scrollbereich: Platz für Toolbar und iOS Home Indicator */
	.reader-content {
		padding: 24px max(16px, env(safe-area-inset-right, 16px))
		         calc(56px + env(safe-area-inset-bottom, 0px))
		         max(16px, env(safe-area-inset-left, 16px));
	}

	/* Artikel-Titel auf kleinen Bildschirmen verkleinern */
	.article-header h1 {
		font-size: 1.8em;
	}

	/* Bottom Toolbar */
	.mobile-toolbar {
		display: flex;
		position: fixed;
		bottom: 0;
		left: 0;
		right: 0;
		height: calc(56px + env(safe-area-inset-bottom, 0px));
		padding-bottom: env(safe-area-inset-bottom, 0px);
		background: var(--color-main-background);
		border-top: 1px solid var(--color-border);
		box-shadow: 0 -2px 8px rgba(0, 0, 0, 0.06);
		z-index: 100;
		transform: translateY(0);
		transition: transform 0.2s ease-in-out;
	}

	/* Beim Runterscrollen ausgeblendet, beim Hochscrollen / am Artikelende wieder sichtbar */
	.mobile-toolbar--hidden {
		transform: translateY(100%);
	}

	.dark-mode .mobile-toolbar {
		background: #1e1e1e;
		border-color: #444;
	}

	/* Gleicher Grund wie beim Desktop-Panel oben: NcButton (secondary) folgt
	   sonst mit Text-, Hintergrund- und Rahmenfarbe dem globalen Nextcloud-
	   Theme statt dem lokal erzwungenen Reader-Dark-Mode. In der flachen
	   Toolbar bewusst transparent statt Pill-Optik. */
	.dark-mode .mobile-toolbar :deep(.button-vue) {
		color: #e0e0e0 !important;
		background-color: transparent !important;
		border-color: transparent !important;
	}

	.dark-mode .mobile-toolbar :deep(.button-vue:active) {
		background-color: rgba(255, 255, 255, 0.08) !important;
	}

	/* Touch-freundliche Button-Größe (44×44pt Minimum) */
	.mobile-toolbar :deep(.button-vue) {
		flex: 1;
		height: 56px;
		min-width: 44px;
		border-radius: 0;
		justify-content: center;
	}

	/* Mehr-Menü: von unten positionieren */
	.mobile-more-menu {
		bottom: calc(56px + env(safe-area-inset-bottom, 0px) + 4px);
		right: 8px;
		top: auto !important;
		transform-origin: bottom right;
	}

	/* Löschen-Button im Mehr-Menü rot */
	.more-menu-danger {
		color: #9b1c1c;
	}

	.more-menu-danger .material-design-icon {
		color: #9b1c1c !important;
	}

	/* prefers-color-scheme spiegelt nur die OS-Einstellung, nicht das in
	   Nextcloud tatsächlich aktive Theme (z. B. wenn Nutzer "Dunkel" explizit
	   wählen, ihr OS aber hell steht). Nextcloud setzt bei aktivem Dark Theme
	   zuverlässig das data-theme-dark-Attribut auf <body> — das ist das
	   korrekte Signal (gleicher Fix wie in ArticleCard.vue). */
	body[data-theme-dark] .more-menu-danger,
	body[data-theme-dark-highcontrast] .more-menu-danger {
		color: #fca5a5;
	}

	body[data-theme-dark] .more-menu-danger .material-design-icon,
	body[data-theme-dark-highcontrast] .more-menu-danger .material-design-icon {
		color: #fca5a5 !important;
	}

	/* Lese-Fortschrittsbalken am unteren Rand: auf Mobile über die fixed
	   Bottom-Toolbar anheben, sonst wäre er dahinter verdeckt. Links/rechts/oben
	   sind von der Toolbar nicht betroffen und bleiben unverändert. */
	.reader-progress-bar--bottom {
		bottom: calc(56px + env(safe-area-inset-bottom, 0px)) !important;
	}
}

/* New-tag form inside tag picker */
.tag-new-form {
	flex-direction: column !important;
	gap: 6px;
	padding: 8px 10px;
	align-items: stretch;
	cursor: default;
}

.tag-new-form:hover {
	background: transparent;
}

.tag-new-row {
	display: flex;
	align-items: center;
	gap: 6px;
}

.tag-new-input {
	width: 100%;
	padding: 4px 8px;
	border: 1px solid var(--color-border, #e0e0e0);
	border-radius: 6px;
	font-size: 0.85em;
	background: var(--color-main-background);
	color: var(--color-main-text);
	outline: none;
	box-sizing: border-box;
}

.tag-new-parent {
	display: flex;
	align-items: center;
	gap: 6px;
	font-size: 0.85em;
	color: var(--color-text-maxcontrast);
}

.tag-new-parent select {
	flex: 1;
	min-width: 0;
}

.tag-new-input:focus {
	border-color: var(--color-primary, #0082c9);
}

.export-menu.dark-mode .tag-new-input {
	background: #2a2a2a;
	border-color: #444;
	color: #e0e0e0;
}

.tag-new-swatches {
	display: flex;
	gap: 4px;
	flex-wrap: wrap;
	flex: 1;
}

.tag-new-swatch {
	width: 14px;
	height: 14px;
	border-radius: 50%;
	cursor: pointer;
	border: 2px solid transparent;
	flex-shrink: 0;
	box-sizing: border-box;
	transition: transform 0.1s;
}

.tag-new-swatch:hover {
	transform: scale(1.25);
}

.tag-new-swatch--active {
	border-color: var(--color-main-text, #222);
}

.tag-new-btn {
	padding: 2px 8px;
	border: none;
	border-radius: 6px;
	background: var(--color-primary, #0082c9);
	color: #fff;
	cursor: pointer;
	font-size: 1em;
	font-weight: 700;
	line-height: 1.6;
	flex-shrink: 0;
}

.tag-new-btn:disabled {
	opacity: 0.35;
	cursor: not-allowed;
}
.reader-progress-bar {
	position: absolute;
	z-index: 5;
	transition: width 0.1s linear, height 0.1s linear;
	pointer-events: none;
}

/* ── Report-Dialog (Kopie aus ArticleCard) ── */
.report-dialog-backdrop {
	position: fixed;
	inset: 0;
	z-index: 10000;
	background: rgba(0, 0, 0, 0.45);
}

.report-dialog {
	position: fixed;
	z-index: 10001;
	top: 50%;
	left: 50%;
	transform: translate(-50%, -50%);
	width: min(420px, calc(100vw - 32px));
	background: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #e0e0e0);
	border-radius: 14px;
	box-shadow: 0 8px 32px rgba(0, 0, 0, 0.22);
	padding: 20px 22px 18px;
}

.report-dialog-title {
	display: flex;
	align-items: center;
	gap: 8px;
	font-size: 15px;
	font-weight: 600;
	color: var(--color-main-text);
	margin-bottom: 8px;
}

.report-dialog-title .material-design-icon {
	color: var(--color-warning, #e6a817);
	opacity: 1;
}

.report-dialog-url {
	font-size: 12px;
	color: var(--color-text-lighter);
	word-break: break-all;
	margin-bottom: 14px;
	max-height: 36px;
	overflow: hidden;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	-webkit-box-orient: vertical;
}

.report-dialog-textarea {
	width: 100%;
	padding: 8px 10px;
	border: 1px solid var(--color-border, #e0e0e0);
	border-radius: 8px;
	font-size: 13px;
	line-height: 1.5;
	resize: vertical;
	background: var(--color-background-dark, #f5f5f7);
	color: var(--color-main-text);
	outline: none;
	box-sizing: border-box;
	font-family: inherit;
	margin-bottom: 14px;
}

.report-dialog-textarea:focus {
	border-color: var(--color-primary, #0082c9);
}

.report-dialog-notice {
	font-size: 12px;
	line-height: 1.4;
	color: var(--color-main-text);
	margin: -4px 0 14px;
}

.report-dialog-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
}

.report-dialog-btn {
	padding: 7px 16px;
	border-radius: 8px;
	border: none;
	font-size: 13px;
	font-weight: 500;
	cursor: pointer;
	transition: filter 0.12s;
}

.report-dialog-btn:disabled {
	opacity: 0.45;
	cursor: not-allowed;
}

.report-dialog-btn--cancel {
	background: var(--color-background-hover, #f0f0f0);
	color: var(--color-main-text);
}

.report-dialog-btn--cancel:not(:disabled):hover {
	filter: brightness(0.94);
}

.report-dialog-btn--submit {
	background: var(--color-primary, #0082c9);
	color: #fff;
}

.report-dialog-btn--submit:not(:disabled):hover {
	filter: brightness(1.12);
}
</style>
