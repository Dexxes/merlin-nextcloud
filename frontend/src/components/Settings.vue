<template>
	<div class="settings-scroll">
	<div class="settings-page">
		<div class="settings-page__top">
			<header class="settings-page__header">
				<h1 class="settings-page__title">
					{{ t('merlin', 'Settings') }}
					<transition name="fade">
						<span v-if="savedFlash" class="settings-page__saved-pill">
							<Check :size="12" />
							{{ t('merlin', 'Saved') }}
						</span>
					</transition>
				</h1>
				<p class="settings-page__subtitle">
					{{ t('merlin', 'Customize how Merlin presents your reading list. Changes save automatically.') }}
				</p>
			</header>

			<TabBar v-model="tab" :tabs="tabs" />
		</div>
		<div class="settings-page__main" :class="{ 'settings-page__main--wide': tab !== 'reading' }">
			<!-- v-show: offene Eingaben bleiben beim Tab-Wechsel erhalten -->
			<!-- ── Reading ─────────────────────────────────────── -->
			<section v-show="tab === 'reading'" class="section">
				<header class="section__head">
					<span class="section__icon"><BookOpen :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Reading') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Typography and layout for the article reader.') }}</p>
					</div>

				</header>

				<!-- Theme -->
				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Theme') }}
						<div class="field__hint">{{ t('merlin', 'Light, dark, or follow your system.') }}</div>
					</div>
					<div class="field__control">
						<div class="swatch-group">
							<button
								v-for="opt in themeOptions"
								:key="opt.value"
								type="button"
								:class="['swatch', 'swatch--theme', `theme-${opt.value}`,
									{ 'is-active': localSettings.theme === opt.value }]"
								@click="setSetting('theme', opt.value)">
								<span class="swatch__preview">
									<span class="swatch__preview-dot" />
								</span>
								<span class="swatch__label">{{ opt.label }}</span>
								<span class="swatch__check"><Check :size="12" /></span>
							</button>
						</div>
					</div>
				</div>

				<!-- Font family -->
				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Font family') }}
						<div class="field__hint">{{ t('merlin', 'Default uses Lora — designed for long-form reading.') }}</div>
					</div>
					<div class="field__control">
						<div class="swatch-group">
							<button
								v-for="opt in fontFamilyOptions"
								:key="opt.value"
								type="button"
								:class="['swatch', 'swatch--font', { 'is-active': localSettings.fontFamily === opt.value }]"
								@click="setSetting('fontFamily', opt.value)">
								<span class="swatch__preview" :style="{ fontFamily: opt.css }">Aa</span>
								<span class="swatch__label">{{ opt.label }}</span>
								<span class="swatch__check"><Check :size="12" /></span>
							</button>
						</div>
					</div>
				</div>

				<!-- Font size -->
				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Font size') }}
						<div class="field__hint">{{ t('merlin', 'Size in pixels for the article body text.') }}</div>
					</div>
					<div class="field__control">
						<div class="slider">
							<div class="slider__track-wrap">
								<div class="slider__track" />
								<div class="slider__fill" :style="{ width: fontSizePct + '%' }" />
								<input
									v-model.number="localSettings.fontSize"
									type="range"
									class="slider__input"
									min="12"
									max="28"
									step="1"
									@change="saveSettings">
								<div class="slider__thumb" :style="{ left: fontSizeThumbLeft }" />
							</div>
							<div class="slider__value">{{ localSettings.fontSize }}px</div>
						</div>
						<div class="slider__ticks slider__ticks--positioned">
							<span class="slider__tick slider__tick--start">{{ t('merlin', 'Small') }}</span>
							<span class="slider__tick slider__tick--default" :style="{ left: fontSizeDefaultTickLeft }">{{ t('merlin', 'Default') }}</span>
							<span class="slider__tick slider__tick--end">{{ t('merlin', 'Large') }}</span>
						</div>
					</div>
				</div>

				<!-- Line height -->
				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Line height') }}
						<div class="field__hint">{{ t('merlin', 'Looser lines feel calmer; tighter lines feel denser.') }}</div>
					</div>
					<div class="field__control">
						<div class="slider">
							<div class="slider__track-wrap">
								<div class="slider__track" />
								<div class="slider__fill" :style="{ width: lineHeightPct + '%' }" />
								<input
									v-model.number="localSettings.lineHeight"
									type="range"
									class="slider__input"
									min="1.2"
									max="2.0"
									step="0.1"
									@change="saveSettings">
								<div class="slider__thumb" :style="{ left: lineHeightThumbLeft }" />
							</div>
							<div class="slider__value">{{ Number(localSettings.lineHeight).toFixed(1) }}</div>
						</div>
						<div class="slider__ticks">
							<span>{{ t('merlin', 'Tight') }}</span>
							<span>{{ t('merlin', 'Default') }}</span>
							<span>{{ t('merlin', 'Airy') }}</span>
						</div>
					</div>
				</div>
			</section>

			<!-- ── Reading progress ────────────────────────────── -->
			<section v-show="tab === 'reading'" class="section">
				<header class="section__head">
					<span class="section__icon"><Clock :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Reading progress') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Pick up where you left off, automatically.') }}</p>
					</div>

				</header>

				<div class="toggle-row">
					<div class="toggle-row__text">
						<div class="toggle-row__title">{{ t('merlin', 'Save reading position') }}</div>
						<div class="toggle-row__hint">
							{{ t('merlin', 'Remembers your scroll position in each article so you can resume later.') }}
						</div>
					</div>
					<button
						type="button"
						:class="['toggle', { 'is-on': localSettings.saveProgress }]"
						:aria-pressed="localSettings.saveProgress"
						:aria-label="t('merlin', 'Save reading position')"
						@click="setSetting('saveProgress', !localSettings.saveProgress)">
						<span class="toggle__switch" />
					</button>
				</div>

				<div class="toggle-row">
					<div class="toggle-row__text">
						<div class="toggle-row__title">{{ t('merlin', 'Resume when opening') }}</div>
						<div class="toggle-row__hint">
							{{ t('merlin', 'When you reopen an article, jump back to where you stopped.') }}
						</div>
					</div>
					<button
						type="button"
						:class="['toggle', { 'is-on': localSettings.resumeOnOpen }]"
						:aria-pressed="localSettings.resumeOnOpen"
						:aria-label="t('merlin', 'Resume when opening')"
						@click="setSetting('resumeOnOpen', !localSettings.resumeOnOpen)">
						<span class="toggle__switch" />
					</button>
				</div>

				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Progress bar position') }}
						<div class="field__hint">{{ t('merlin', 'Where the reading-progress bar appears. “Off” hides it entirely.') }}</div>
					</div>
					<div class="field__control">
						<div
							class="segmented"
							role="radiogroup"
							:aria-label="t('merlin', 'Progress bar position')"
							@keydown="onSegmentedKeydown($event, progressEdgeOptions, 'progressEdge')">
							<button
								v-for="opt in progressEdgeOptions"
								:key="opt.value"
								type="button"
								role="radio"
								:aria-checked="localSettings.progressEdge === opt.value"
								:tabindex="localSettings.progressEdge === opt.value ? 0 : -1"
								:class="['segmented__item', { 'is-active': localSettings.progressEdge === opt.value }]"
								@click="setSetting('progressEdge', opt.value)">
								{{ opt.label }}
							</button>
						</div>
					</div>
				</div>

				<!-- Accent color -->
				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Accent color') }}
						<div class="field__hint">{{ t('merlin', 'Color of the reading-progress bar, shared with iOS and Android.') }}</div>
					</div>
					<div class="field__control">
						<div class="swatch-group">
							<button
								v-for="opt in accentColorOptions"
								:key="opt.value"
								type="button"
								:class="['swatch', 'swatch--color', { 'is-active': localSettings.accentColor === opt.value }]"
								:aria-label="opt.label"
								@click="setSetting('accentColor', opt.value)">
								<span class="swatch__preview" :style="{ background: opt.value }" />
								<span class="swatch__check"><Check :size="12" /></span>
							</button>
							<label class="swatch swatch--color-custom" :class="{ 'is-active': isCustomAccentColor }">
								<span class="swatch__preview swatch__preview--custom">
									<input
										type="color"
										class="color-input"
										:value="localSettings.accentColor"
										@input="setSetting('accentColor', clampAccentLightness($event.target.value))">
								</span>
								<span class="swatch__label">{{ t('merlin', 'Custom') }}</span>
								<span class="swatch__check"><Check :size="12" /></span>
							</label>
						</div>
					</div>
				</div>
			</section>

			<!-- ── Library ─────────────────────────────────────── -->
			<section v-show="tab === 'library'" class="section">
				<header class="section__head">
					<span class="section__icon"><ViewGrid :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Library') }}</h2>
						<p class="section__desc">{{ t('merlin', 'What you see when you open Merlin.') }}</p>
					</div>
	
				</header>

				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Default view') }}
						<div class="field__hint">{{ t('merlin', 'Where the app lands when you open it.') }}</div>
					</div>
					<div class="field__control">
						<div
							class="segmented"
							role="radiogroup"
							:aria-label="t('merlin', 'Default view')"
							@keydown="onSegmentedKeydown($event, defaultViewOptions, 'defaultView')">
							<button
								v-for="opt in defaultViewOptions"
								:key="opt.value"
								type="button"
								role="radio"
								:aria-checked="localSettings.defaultView === opt.value"
								:tabindex="localSettings.defaultView === opt.value ? 0 : -1"
								:class="['segmented__item', { 'is-active': localSettings.defaultView === opt.value }]"
								@click="setSetting('defaultView', opt.value)">
								<component :is="opt.icon" :size="14" />
								{{ opt.label }}
							</button>
						</div>
					</div>
				</div>
			</section>

			<!-- ── Retention ───────────────────────────────────── -->
			<section v-show="tab === 'library'" class="section">
				<header class="section__head">
					<span class="section__icon"><ArchiveClockOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Retention period') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Archived articles can be deleted automatically. The period counts from the day you archive an article; articles that are not archived are kept.') }}</p>
					</div>
				</header>

				<div v-for="field in retentionFields" :key="field.key" class="field">
					<div class="field__label">
						{{ field.label }}
						<div class="field__hint">{{ retentionHint(field) }}</div>
					</div>
					<div class="field__control">
						<div
							class="segmented segmented--wrap"
							role="radiogroup"
							:aria-label="field.label">
							<button
								v-for="opt in retentionOptions(field)"
								:key="opt.value"
								type="button"
								role="radio"
								:disabled="opt.disabled"
								:aria-checked="localSettings[field.key] === opt.value"
								:class="['segmented__item', { 'is-active': localSettings[field.key] === opt.value }]"
								@click="setSetting(field.key, opt.value)">
								{{ opt.label }}
							</button>
						</div>
						<label class="retention-custom">
							<span class="retention-custom__label">{{ t('merlin', 'Custom value in days') }}</span>
							<input
								type="number"
								class="retention-custom__input"
								min="1"
								:max="retentionMax(field) || 36500"
								step="1"
								inputmode="numeric"
								:value="localSettings[field.key] || ''"
								:placeholder="t('merlin', 'e.g. 45')"
								@change="setRetentionDays(field, $event)"
								@keyup.enter="$event.target.blur()">
						</label>
						<div v-if="retentionMessages[field.key]" class="retention-custom__message" role="status">
							{{ retentionMessages[field.key] }}
						</div>
					</div>
				</div>
			</section>

			<!-- ── Reminders ───────────────────────────────────── -->
			<section v-show="tab === 'reminders'" class="section">
				<header class="section__head">
					<span class="section__icon"><BellOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Reminders') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Times of the quick choices, used on all devices.') }}</p>
					</div>
				</header>

				<div v-for="field in reminderTimeFields" :key="field.key" class="field">
					<div class="field__label">{{ field.label }}</div>
					<div class="field__control">
						<input
							type="time"
							:aria-label="field.label"
							:value="localSettings[field.key] || field.fallback"
							@change="$event.target.value && setSetting(field.key, $event.target.value)">
					</div>
				</div>
			</section>

			<!-- ── Tags ────────────────────────────────────────── -->
			<section v-show="tab === 'library'" v-if="tags.length" class="section">
				<header class="section__head">
					<span class="section__icon"><TagOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Tags') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Hide articles with these tags from your reading list.') }}</p>
					</div>
				</header>

				<div class="field">
					<div class="field__label">
						{{ t('merlin', 'Excluded tags') }}
						<div class="field__hint">{{ t('merlin', 'Articles with an excluded tag are hidden everywhere except when filtering by that tag directly.') }} {{ t('merlin', 'Excluding a tag also hides its sub-tags.') }}</div>
					</div>
					<div class="field__control">
						<div class="tag-toggle-group">
							<!-- Tree order; sub-tags show their path. Excluding a tag
							     also hides its sub-tags. -->
							<button
								v-for="{ tag } in tagRows"
								:key="tag.id"
								type="button"
								:class="['tag-toggle', { 'is-excluded': isTagExcluded(tag.id) }]"
								@click="toggleExcludedTag(tag.id)">
								<span class="tag-toggle__dot" :style="{ backgroundColor: tag.color }" />
								<span class="tag-toggle__label">{{ tagPath(tags, tag) }}</span>
								<Close v-if="isTagExcluded(tag.id)" :size="12" />
							</button>
						</div>
					</div>
				</div>
			</section>

			<!-- ── Paywall subscriptions ──────────────────────── -->
			<section v-show="tab === 'access'" v-if="paywallDomains.length" class="section">
				<header class="section__head">
					<span class="section__icon"><LockOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Paywall subscriptions') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Store your own subscription login for supported paywalled websites (like Tagesspiegel Plus) so Merlin can save the full article instead of the paywalled excerpt. Your password is stored encrypted and only used to log in on your behalf.') }}</p>
					</div>
				</header>

				<div v-if="credError" class="credential-alert credential-alert--error">
					{{ credError }}
					<button class="credential-alert__dismiss" @click="credError = ''"><Close :size="14" /></button>
				</div>
				<div v-if="credNotice" class="credential-alert credential-alert--ok">{{ credNotice }}</div>

				<div v-for="entry in paywallDomains" :key="entry.domain" class="credential-row">
					<div class="credential-row__head">
						<div class="credential-row__name">
							<span class="credential-row__domain">{{ entry.domain }}</span>
							<span class="credential-status" :class="credentialStatusClass(entry)">
								{{ credentialStatusLabel(entry) }}
							</span>
						</div>
						<div class="credential-row__actions">
							<button
								type="button"
								class="pill-btn"
								:disabled="credSaving"
								:aria-expanded="credentialFormDomain === entry.domain"
								@click="toggleCredentialForm(entry.domain)">
								{{ entry.credential ? t('merlin', 'Update login') : t('merlin', 'Connect') }}
							</button>
							<button
								v-if="entry.credential && sharingEnabled"
								type="button"
								class="pill-btn"
								:disabled="credSaving"
								:aria-expanded="shareDomain === entry.domain"
								@click="toggleShareForm(entry.domain)">
								{{ t('merlin', 'Share') }}
							</button>
							<button
								v-if="entry.credential"
								type="button"
								class="pill-btn pill-btn--danger"
								:disabled="credSaving"
								@click="removeCredential(entry.domain)">
								{{ t('merlin', 'Remove') }}
							</button>
						</div>
					</div>

					<div v-for="share in entry.incoming" :key="share.id" class="share-line">
						<span :class="{ 'share-line__unusable': !share.usable }">
							{{ share.usable
								? t('merlin', 'Shared by {name}', { name: share.owner }, undefined, { escape: false })
								: t('merlin', 'Shared by {name} – currently not usable', { name: share.owner }, undefined, { escape: false }) }}
						</span>
						<button type="button" class="pill-btn pill-btn--danger" :disabled="credSaving" @click="removeShare(share.id)">
							{{ t('merlin', 'Remove') }}
						</button>
					</div>

					<div v-if="entry.outgoing.length" class="share-line share-line--chips">
						<span class="share-line__label">{{ t('merlin', 'Shared with') }}</span>
						<span v-for="share in entry.outgoing" :key="share.id" class="share-chip">
							{{ share.name }}
							<button
								type="button"
								class="share-chip__remove"
								:disabled="credSaving"
								:title="t('merlin', 'Stop sharing')"
								:aria-label="`${t('merlin', 'Stop sharing')}: ${share.name}`"
								@click="removeShare(share.id)">
								<Close :size="14" />
							</button>
						</span>
					</div>

					<form
						v-if="shareDomain === entry.domain"
						class="credential-form"
						@submit.prevent="addShare(entry.domain)">
						<label :for="`merlin-share-${entry.domain}`">{{ t('merlin', 'Username or email address of the other account') }}</label>
						<div class="credential-form__inline">
							<input
								:id="`merlin-share-${entry.domain}`"
								v-model="shareRecipient"
								type="text"
								autocomplete="off"
								required>
							<button type="submit" class="pill-btn pill-btn--primary" :disabled="credSaving">
								{{ t('merlin', 'Share') }}
							</button>
							<button type="button" class="pill-btn" :disabled="credSaving" @click="shareDomain = null">
								{{ t('merlin', 'Cancel') }}
							</button>
						</div>
						<p class="credential-form__hint">{{ t('merlin', 'You can share a connected subscription with other accounts on this server. They can use it to save articles but never see your username or password. Publishers often do not allow sharing a subscription.') }}</p>
					</form>

					<form
						v-if="credentialFormDomain === entry.domain"
						class="credential-form"
						@submit.prevent="saveCredential(entry.domain)">
						<label :for="`merlin-cred-username-${entry.domain}`">{{ t('merlin', 'Email or username') }}</label>
						<input
							:id="`merlin-cred-username-${entry.domain}`"
							v-model="credForm.username"
							type="text"
							autocomplete="username"
							required>

						<label :for="`merlin-cred-password-${entry.domain}`">{{ t('merlin', 'Password') }}</label>
						<input
							:id="`merlin-cred-password-${entry.domain}`"
							v-model="credForm.password"
							type="password"
							autocomplete="current-password"
							required>

						<div class="credential-form__actions">
							<button type="submit" class="pill-btn pill-btn--primary" :disabled="credSaving">
								{{ credSaving ? t('merlin', 'Checking…') : t('merlin', 'Save and log in') }}
							</button>
							<button type="button" class="pill-btn" :disabled="credSaving" @click="cancelCredentialForm">
								{{ t('merlin', 'Cancel') }}
							</button>
						</div>
					</form>
				</div>
			</section>

			<!-- ── Library card (Genios) ──────────────────────── -->
			<section v-show="tab === 'access'" v-if="geniosLibraries.length" class="section">
				<header class="section__head">
					<span class="section__icon"><CardAccountDetailsOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Library card (Genios)') }}</h2>
						<p class="section__desc">{{ t('merlin', 'With the Genios database, libraries give access to press articles that are otherwise restricted by a paywall.') }}</p>
					</div>
				</header>
				<GeniosLibraryPicker
					:selected="geniosSelectedIds"
					@change="saveGeniosLibraries" />
			</section>

			<!-- ── Merlin apps and extensions ──────────────────── -->
			<section v-show="tab === 'apps'" class="section">
				<header class="section__head">
					<span class="section__icon"><Devices :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'Merlin apps and extensions') }}</h2>
						<p class="section__desc">{{ t('merlin', 'Save to Merlin from your browser, your emails and your phone.') }}</p>
					</div>
				</header>

				<div v-for="app in merlinApps" :key="app.name" class="field">
					<div class="field__label">
						{{ app.name }}
						<div class="field__hint">{{ app.hint }}</div>
					</div>
					<div class="field__control">
						<a class="about-links__link" :href="app.url" target="_blank" rel="noopener noreferrer">{{ app.action }}</a>
					</div>
				</div>
			</section>

			<!-- ── About ───────────────────────────────────────── -->
			<section v-show="tab === 'about'" class="section">
				<header class="section__head">
					<span class="section__icon"><InformationOutline :size="18" /></span>
					<div>
						<h2 class="section__title">{{ t('merlin', 'About Merlin') }}</h2>
						<p class="section__desc">{{ t('merlin', 'App version, developer, and useful links.') }}</p>
					</div>
				</header>

				<div class="field">
					<div class="field__label">{{ t('merlin', 'Version') }}</div>
					<div class="field__control">{{ versionLabel || '—' }}</div>
				</div>

				<div class="field">
					<div class="field__label">{{ t('merlin', 'Developer') }}</div>
					<div class="field__control">{{ appInfo.author || '—' }}</div>
				</div>

				<div class="field">
					<div class="field__label">{{ t('merlin', 'License') }}</div>
					<div class="field__control">{{ licenceLabel || '—' }}</div>
				</div>

				<div v-if="appInfo.website || appInfo.bugs || appInfo.donate" class="about-links">
					<a
						v-if="appInfo.website"
						class="about-links__link"
						:href="appInfo.website"
						target="_blank"
						rel="noopener noreferrer">
						{{ t('merlin', 'Source code on GitHub') }}
					</a>
					<a
						v-if="appInfo.bugs"
						class="about-links__link"
						:href="appInfo.bugs"
						target="_blank"
						rel="noopener noreferrer">
						{{ t('merlin', 'Report a bug') }}
					</a>
					<a
						v-if="appInfo.donate"
						class="about-links__link"
						:href="appInfo.donate"
						target="_blank"
						rel="noopener noreferrer">
						{{ t('merlin', 'Donate') }}
					</a>
				</div>
			</section>

			<div class="settings-page__footer">
				<button class="btn btn--ghost" @click="resetAll">
					<Refresh :size="14" />
					{{ t('merlin', 'Reset all to defaults') }}
				</button>
				<span class="settings-page__footer-note">
					{{ t('merlin', 'Settings sync automatically across your devices.') }}
				</span>
			</div>
		</div>
		<SettingsPreview v-show="tab === 'reading'" :settings="localSettings" />
		</div>
</div>
</template>

<script>
import { mapState, mapActions } from 'vuex'
import { loadState } from '../platform/index.js'
import BookOpen from 'vue-material-design-icons/BookOpen.vue'
import Clock from 'vue-material-design-icons/Clock.vue'
import ViewGrid from 'vue-material-design-icons/ViewGrid.vue'
import ArchiveClockOutline from 'vue-material-design-icons/ArchiveClockOutline.vue'
import Refresh from 'vue-material-design-icons/Refresh.vue'
import Check from 'vue-material-design-icons/Check.vue'
import Inbox from 'vue-material-design-icons/Inbox.vue'
import Star from 'vue-material-design-icons/Star.vue'
import TagOutline from 'vue-material-design-icons/TagOutline.vue'
import { flattenTree, tagPath } from '../tag-tree'
import Close from 'vue-material-design-icons/Close.vue'
import Devices from 'vue-material-design-icons/Devices.vue'
import InformationOutline from 'vue-material-design-icons/InformationOutline.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import SettingsPreview from './SettingsPreview.vue'
import TabBar from './TabBar.vue'
import { markRaw } from 'vue'
import {
	deleteSiteCredential,
	deleteSiteShare,
	listSiteCredentials,
	saveSiteCredential,
	shareSiteCredential,
} from '../api/siteCredentials.js'
import CardAccountDetailsOutline from 'vue-material-design-icons/CardAccountDetailsOutline.vue'
import GeniosLibraryPicker from './GeniosLibraryPicker.vue'
import { selectedGeniosLibraries } from '../genios.js'

// Kleine, abhängigkeitsfreie Hex<->HSL-Konvertierung, nur für clampAccentLightness()
// unten gebraucht (Kontrastproblem: sehr helle Akzentfarben verschlucken das
// schwebende Dock im Reader, siehe ArticleReader.vue dockStyle()).
function hexToHsl(hex) {
	const r = parseInt(hex.slice(1, 3), 16) / 255
	const g = parseInt(hex.slice(3, 5), 16) / 255
	const b = parseInt(hex.slice(5, 7), 16) / 255
	const max = Math.max(r, g, b); const min = Math.min(r, g, b)
	let h = 0; let s = 0; const l = (max + min) / 2
	if (max !== min) {
		const d = max - min
		s = l > 0.5 ? d / (2 - max - min) : d / (max + min)
		switch (max) {
		case r: h = (g - b) / d + (g < b ? 6 : 0); break
		case g: h = (b - r) / d + 2; break
		default: h = (r - g) / d + 4; break
		}
		h /= 6
	}
	return { h, s, l }
}

function hslToHex(h, s, l) {
	let r, g, b
	if (s === 0) {
		r = g = b = l
	} else {
		const hue2rgb = (p, q, t) => {
			if (t < 0) t += 1
			if (t > 1) t -= 1
			if (t < 1 / 6) return p + (q - p) * 6 * t
			if (t < 1 / 2) return q
			if (t < 2 / 3) return p + (q - p) * (2 / 3 - t) * 6
			return p
		}
		const q = l < 0.5 ? l * (1 + s) : l + s - l * s
		const p = 2 * l - q
		r = hue2rgb(p, q, h + 1 / 3)
		g = hue2rgb(p, q, h)
		b = hue2rgb(p, q, h - 1 / 3)
	}
	const toHex = v => Math.round(v * 255).toString(16).padStart(2, '0')
	return `#${toHex(r)}${toHex(g)}${toHex(b)}`.toUpperCase()
}

// Lizenz-Identifier aus info.xml (SPDX-ähnliche Kurzform) auf den vollen SPDX-Namen
// gemappt; unbekannte Kürzel werden roh angezeigt statt die Section fehlschlagen zu lassen.
const LICENCE_LABELS = {
	agpl: 'AGPL-3.0-or-later',
}

import BellOutline from 'vue-material-design-icons/BellOutline.vue'
import { REMINDER_TIME_DEFAULTS } from '../reminder-times'
const DEFAULTS = {
	theme: 'auto',
	fontFamily: 'default',
	fontSize: 17,
	lineHeight: 1.6,
	defaultView: 'pages-unread', // Vereinheitlicht mit PHP-Default in SettingsController.php
	saveProgress: true,
	progressEdge: 'left',
	resumeOnOpen: true,
	accentColor: '#FF3B30',
	excludedTagIds: [],
	retentionDays: 0,
	retentionFavoritesDays: 0,
	...REMINDER_TIME_DEFAULTS,
}

// Auswahl der Löschfrist in Tagen; 0 = so lange wie der Admin erlaubt.
const RETENTION_CHOICES = [7, 30, 90, 180, 365]
// Obergrenze wie RetentionPolicy::MAX_DAYS auf dem Server.
const RETENTION_MAX_DAYS = 36500

export default {
	name: 'Settings',

	components: {
		TabBar,
		BookOpen, Clock, ViewGrid, ArchiveClockOutline, Refresh, Check,
		Inbox, Star, TagOutline, Close,
		Devices,
		InformationOutline, LockOutline, SettingsPreview,
		CardAccountDetailsOutline, GeniosLibraryPicker, BellOutline,
	},

	props: {
		// Tab, mit dem die Seite öffnet ('reading', 'library', 'reminders', 'access', 'apps', 'about').
		initialTab: {
			type: String,
			default: 'reading',
		},
	},

	data() {
		return {
			tab: this.initialTab,
			localSettings: { ...DEFAULTS },
			// Vom Server per Initial-State geliefert (siehe PageController::buildAppInfo());
			// leeres Objekt als Fallback, falls appInfo aus irgendeinem Grund fehlt.
			appInfo: loadState('appInfo', {}),
			savedFlash: false,
			// Rückmeldung zur freien Tage-Eingabe, je Feld (retentionDays/retentionFavoritesDays).
			retentionMessages: {},
			// Paywall-Abo-Zugangsdaten (Tagesspiegel Plus & Co.) - kein Initial-State
			// vom Server, da diese Seite (anders als die Nextcloud-Personal-Settings)
			// Teil des normalen App-Ladens ist und den zusätzlichen Payload nicht auf
			// jeder Seite mitschleppen soll; wird stattdessen bei mounted() geladen.
			credentials: [],
			availableDomains: [],
			credentialFormDomain: null,
			credForm: { username: '', password: '' },
			credSaving: false,
			sharingEnabled: false,
			shares: [],
			sharedWithMe: [],
			shareDomain: null,
			shareRecipient: '',
			credError: '',
			credNotice: '',
			_flashTimer: null,

			themeOptions: [
				{ value: 'light', label: t('merlin', 'Light') },
				{ value: 'dark',  label: t('merlin', 'Dark') },
				{ value: 'auto',  label: t('merlin', 'Auto') },
				{ value: 'sepia', label: t('merlin', 'Sepia') },
			],
			fontFamilyOptions: [
				{ value: 'default',    label: 'Lora',  css: "'Lora', Georgia, serif" },
				{ value: 'serif',      label: t('merlin', 'Serif'), css: "Georgia, 'Times New Roman', serif" },
				{ value: 'sans-serif', label: t('merlin', 'Sans'),  css: "-apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif" },
				{ value: 'monospace',  label: t('merlin', 'Mono'),  css: "'Courier New', Courier, monospace" },
			],
			progressEdgeOptions: [
				{ value: 'left',   label: t('merlin', 'Left') },
				{ value: 'right',  label: t('merlin', 'Right') },
				{ value: 'top',    label: t('merlin', 'Top') },
				{ value: 'bottom', label: t('merlin', 'Bottom') },
				{ value: 'off',    label: t('merlin', 'Off') },
			],
			defaultViewOptions: [
				{ value: 'pages-unread',    label: t('merlin', 'Unread'),    icon: 'Inbox' },
				{ value: 'pages-favorites', label: t('merlin', 'Favorites'), icon: 'Star' },
			],
			// Feste Farbpalette analog zu PreferencesStore (iOS/Android); Reihenfolge
			// orientiert sich am ursprünglichen Default '#FF3B30' (iOS-Rot) an erster Stelle.
			accentColorOptions: [
				{ value: '#FF3B30', label: t('merlin', 'Red') },
				{ value: '#FF9500', label: t('merlin', 'Orange') },
				{ value: '#FFCC00', label: t('merlin', 'Yellow') },
				{ value: '#34C759', label: t('merlin', 'Green') },
				{ value: '#0082C9', label: t('merlin', 'Blue') },
				{ value: '#5856D6', label: t('merlin', 'Purple') },
			],
		}
	},

	computed: {
		tabs() {
			const access = this.paywallDomains.length || this.geniosLibraries.length
			return [
				{ id: 'reading', label: this.t('merlin', 'Reading'), icon: markRaw(BookOpen) },
				{ id: 'library', label: this.t('merlin', 'Library'), icon: markRaw(ViewGrid) },
				{ id: 'reminders', label: this.t('merlin', 'Reminders'), icon: markRaw(BellOutline) },
				access && { id: 'access', label: this.t('merlin', 'Paywall'), icon: markRaw(LockOutline) },
				{ id: 'apps', label: this.t('merlin', 'Merlin apps and extensions'), icon: markRaw(Devices) },
				{ id: 'about', label: this.t('merlin', 'About Merlin'), icon: markRaw(InformationOutline) },
			].filter(Boolean)
		},

		merlinApps() {
			const browserHint = this.t('merlin', 'Save pages and links from your browser.')
			const addon = this.t('merlin', 'Get add-on')
			return [
				{ name: 'Firefox', hint: browserHint, action: addon, url: 'https://addons.mozilla.org/firefox/addon/merlin-leseliste/' },
				{ name: 'Edge', hint: browserHint, action: addon, url: 'https://microsoftedge.microsoft.com/addons/detail/merlin-leseliste/lmjhhgkmajnifnbjpoadmholldfafhjg' },
				{ name: 'Thunderbird', hint: this.t('merlin', 'Save links and entire emails.'), action: addon, url: 'https://addons.thunderbird.net/thunderbird/addon/merlin/' },
				{ name: 'Android', hint: this.t('merlin', 'Save from the share menu and read on the go. APK from GitHub.'), action: this.t('merlin', 'Download'), url: 'https://github.com/Dexxes/merlin-android/releases/latest' },
			]
		},

		...mapState(['settings', 'tags', 'geniosLibraries']),

		reminderTimeFields() {
			return [
				['reminderEveningTime', this.t('merlin', 'Time for “This evening”')],
				['reminderMorningTime', this.t('merlin', 'Time for “Tomorrow”')],
				['reminderWeekendTime', this.t('merlin', 'Time for “Weekend” (Saturday)')],
				['reminderNextWeekTime', this.t('merlin', 'Time for “Next week” (Monday)')],
			].map(([key, label]) => ({ key, label, fallback: REMINDER_TIME_DEFAULTS[key] }))
		},

		tagRows() {
			return flattenTree(this.tags)
		},

		// Zwei Fristen mit derselben Logik: normale Artikel und Favoriten. maxKey/
		// effectiveKey sind die nur lesenden Werte aus GET /api/settings.
		retentionFields() {
			return [
				{ key: 'retentionDays', maxKey: 'retentionMaxDays', effectiveKey: 'retentionEffectiveDays', label: this.t('merlin', 'Delete archived articles after') },
				{ key: 'retentionFavoritesDays', maxKey: 'retentionFavoritesMaxDays', effectiveKey: 'retentionFavoritesEffectiveDays', label: this.t('merlin', 'Delete archived favorites after') },
			]
		},

		lineHeightPct() {
			const min = 1.2; const max = 2.0
			return ((this.localSettings.lineHeight - min) / (max - min)) * 100
		},

		fontSizePct() {
			const min = 12; const max = 28
			return ((Number(this.localSettings.fontSize) - min) / (max - min)) * 100
		},

		// Der native Range-Thumb bleibt immer innerhalb der Spurbreite (an den Enden um
		// den halben Thumb-Durchmesser eingerückt). Der Fake-Thumb nutzte bisher reines
		// `left: pct%`, wodurch er an 0%/100% zur Hälfte über den Rand hinausragte.
		// THUMB_RADIUS (9px) entspricht der Hälfte der .slider__thumb-Breite (18px).
		fontSizeThumbLeft() {
			return this._thumbLeft(this.fontSizePct)
		},

		lineHeightThumbLeft() {
			return this._thumbLeft(this.lineHeightPct)
		},

		// Der "Default"-Tick saß bisher optisch mittig (space-between), obwohl 17px auf
		// der Skala 12–28 nicht in der Mitte liegt (das wäre 20). Position wird stattdessen
		// exakt wie beim Thumb aus dem tatsächlichen Default-Wert berechnet.
		fontSizeDefaultTickLeft() {
			const min = 12; const max = 28
			const pct = ((DEFAULTS.fontSize - min) / (max - min)) * 100
			return this._thumbLeft(pct)
		},

		// Zeigt den "Custom"-Swatch als aktiv, wenn die aktuelle Farbe nicht
		// in der vordefinierten Palette enthalten ist (z.B. von Mobile-Apps gesetzt).
		isCustomAccentColor() {
			return !this.accentColorOptions.some(opt => opt.value === this.localSettings.accentColor)
		},

		// "1.0.4 (c344b51)" wenn eine Build-Kennung vorhanden ist, sonst nur die Version.
		versionLabel() {
			if (!this.appInfo.version) return ''
			return this.appInfo.build ? `${this.appInfo.version} (${this.appInfo.build})` : this.appInfo.version
		},

		licenceLabel() {
			const raw = this.appInfo.licence
			if (!raw) return ''
			return LICENCE_LABELS[raw] || raw
		},

		geniosSelectedIds() {
			return selectedGeniosLibraries(this.localSettings.geniosLibraries, this.geniosLibraries).map(l => l.id)
		},

		/** Verbundene Domains zuerst, Rest alphabetisch (siehe credentials/availableDomains). */
		paywallDomains() {
			const byDomain = new Map(this.credentials.map(c => [c.domain, c]))
			return [...this.availableDomains]
				.sort((a, b) => a.localeCompare(b))
				.map(domain => ({
					domain,
					credential: byDomain.get(domain) || null,
					outgoing: this.shares.filter(s => s.domain === domain),
					incoming: this.sharedWithMe.filter(s => s.domain === domain),
				}))
				.sort((a, b) => (b.credential ? 1 : 0) - (a.credential ? 1 : 0))
		},
	},

	watch: {
		settings: {
			immediate: true,
			handler(s) {
				// excludedTagIds kommt vom Backend als JSON-String (siehe SettingsController.php
				// DEFAULT_SETTINGS) und muss für die Checkbox-Liste als Array vorliegen.
				const excludedTagIds = this.parseExcludedTagIds(s && s.excludedTagIds)
				this.localSettings = { ...DEFAULTS, ...s, excludedTagIds }
			},
		},
	},

	mounted() {
		// Tags werden normalerweise schon von App.vue geladen; falls die Settings-Seite
		// aber isoliert (z.B. per Deep-Link) aufgerufen wird, fehlt state.tags sonst.
		if (!this.tags.length) {
			this.fetchTags()
		}
		this.refreshCredentials()
	},

	beforeUnmount() {
		clearTimeout(this._flashTimer)
	},

	methods: {
		...mapActions(['updateSettings', 'fetchTags', 'fetchLoginCapableDomains', 'saveGeniosLibraries']),

		// Verhindert nahezu weiße/sehr helle Akzentfarben: Der schwebende Dock im Reader
		// hat einen weißen/hellen Icon-Vordergrund bei dunklen Akzenten, aber bei sehr
		// hellen Akzenten (nahe Weiß) verschwindet der Dock selbst fast unsichtbar vor
		// dem hellen Hintergrund. Deckelt die HSL-Helligkeit statt die Farbe abzulehnen,
		// damit der Colorpicker trotzdem nutzbar bleibt.
		clampAccentLightness(hex) {
			const MAX_LIGHTNESS = 0.82
			const { h, s, l } = hexToHsl(hex)
			if (l <= MAX_LIGHTNESS) return hex
			return hslToHex(h, s, MAX_LIGHTNESS)
		},

		// Siehe fontSizeThumbLeft/lineHeightThumbLeft: hält den Fake-Thumb (und den
		// Default-Tick) innerhalb der Spurbreite, analog zum nativen Range-Thumb.
		_thumbLeft(pct) {
			const THUMB_RADIUS = 9
			return `calc(${THUMB_RADIUS}px + (100% - ${THUMB_RADIUS * 2}px) * ${pct / 100})`
		},

		setSetting(key, value) {
			this.localSettings = { ...this.localSettings, [key]: value }
			this.saveSettings()
		},

		// Backend liefert/erwartet excludedTagIds als JSON-Array-String (analog zum
		// Set<Int> auf iOS/Android); robust gegen leere/kaputte Werte beim ersten Laden.
		parseExcludedTagIds(raw) {
			if (Array.isArray(raw)) return raw
			try {
				const parsed = JSON.parse(raw || '[]')
				return Array.isArray(parsed) ? parsed : []
			} catch {
				return []
			}
		},

		// WAI-ARIA "radiogroup"-Pattern: Pfeiltasten wechseln die Auswahl und wandern
		// mit dem Fokus mit (roving tabindex), Home/End springen an die Enden.
		// Ersetzt das vorherige role="tablist"/"tab", das ohne zugehörige Tabpanels
		// semantisch falsch war und keine Pfeiltasten-Navigation anbot.
		onSegmentedKeydown(event, options, settingKey) {
			const nav = { ArrowRight: 1, ArrowDown: 1, ArrowLeft: -1, ArrowUp: -1 }
			let nextIndex
			const currentIndex = options.findIndex(opt => opt.value === this.localSettings[settingKey])

			if (event.key in nav) {
				nextIndex = (currentIndex + nav[event.key] + options.length) % options.length
			} else if (event.key === 'Home') {
				nextIndex = 0
			} else if (event.key === 'End') {
				nextIndex = options.length - 1
			} else {
				return
			}

			event.preventDefault()
			this.setSetting(settingKey, options[nextIndex].value)
			this.$nextTick(() => {
				event.currentTarget.querySelectorAll('[role="radio"]')[nextIndex]?.focus()
			})
		},

		retentionMax(field) {
			return Number(this.settings[field.maxKey]) || 0
		},

		/**
		 * Freie Eingabe der Tage: leer oder 0 = keine eigene Frist, Werte über
		 * dem Admin-Maximum werden auf das Maximum gesetzt (der Server würde
		 * ohnehin nur das Minimum anwenden, so sieht der Nutzer, was gilt).
		 */
		setRetentionDays(field, event) {
			const raw = String(event.target.value ?? '').trim()
			this.retentionMessages = { ...this.retentionMessages, [field.key]: '' }
			let days = raw === '' ? 0 : Number(raw)
			if (!Number.isInteger(days) || days < 0) {
				this.retentionMessages = { ...this.retentionMessages, [field.key]: this.t('merlin', 'Please enter a whole number of days. An empty field removes your own period.') }
				event.target.value = this.localSettings[field.key] || ''
				return
			}
			const max = this.retentionMax(field)
			if (max > 0 && days > max) {
				days = max
				this.retentionMessages = {
					...this.retentionMessages,
					[field.key]: this.n('merlin', 'Your server allows at most %n day. That value was saved.', 'Your server allows at most %n days. That value was saved.', max),
				}
			}
			days = Math.min(days, RETENTION_MAX_DAYS)
			event.target.value = days || ''
			this.setSetting(field.key, days)
		},

		retentionOptions(field) {
			const max = this.retentionMax(field)
			const current = Number(this.localSettings[field.key]) || 0
			// Ein anderswo (z. B. iOS) gesetzter Wert außerhalb der Auswahl bleibt sichtbar.
			const values = [...new Set([...RETENTION_CHOICES, ...(current > 0 ? [current] : [])])].sort((a, b) => a - b)
			return [
				{
					value: 0,
					label: max > 0
						? this.n('merlin', 'Maximum (%n day)', 'Maximum (%n days)', max)
						: this.t('merlin', 'Never'),
					disabled: false,
				},
				...values.map(days => ({
					value: days,
					label: this.n('merlin', '%n day', '%n days', days),
					disabled: max > 0 && days > max,
				})),
			]
		},

		retentionHint(field) {
			const effective = Number(this.settings[field.effectiveKey]) || 0
			if (effective === 0) {
				return this.t('merlin', 'Nothing is deleted automatically.')
			}
			return this.n('merlin',
				'Deleted %n day after archiving. Takes effect with the next daily cleanup.',
				'Deleted %n days after archiving. Takes effect with the next daily cleanup.',
				effective)
		},

		tagPath,

		isTagExcluded(tagId) {
			return this.localSettings.excludedTagIds.includes(tagId)
		},

		toggleExcludedTag(tagId) {
			const current = this.localSettings.excludedTagIds
			const next = this.isTagExcluded(tagId)
				? current.filter(id => id !== tagId)
				: [...current, tagId]
			this.setSetting('excludedTagIds', next)
		},

		async saveSettings() {
			try {
				// excludedTagIds muss als JSON-String raus, da SettingsController::update()
				// jeden Wert mit (string) castet — ein Array würde sonst zu "Array" verstümmelt.
				const payload = {
					...this.localSettings,
					excludedTagIds: JSON.stringify(this.localSettings.excludedTagIds),
				}
				await this.updateSettings(payload)
				this.savedFlash = true
				clearTimeout(this._flashTimer)
				this._flashTimer = setTimeout(() => { this.savedFlash = false }, 1600)
			} catch (error) {
				console.error('Failed to save settings:', error)
			}
		},

		resetAll() {
			// Der Bibliotheksausweis ist keine Leseeinstellung und bleibt.
			const { geniosLibraries, geniosAsked } = this.localSettings
			this.localSettings = { ...DEFAULTS, geniosLibraries, geniosAsked }
			this.saveSettings()
		},

		async refreshCredentials() {
			try {
				const data = await listSiteCredentials()
				this.credentials = data.credentials
				this.availableDomains = data.availableDomains
				this.sharingEnabled = Boolean(data.sharingEnabled)
				this.shares = data.shares || []
				this.sharedWithMe = data.sharedWithMe || []
			} catch (e) {
				// Still schweigen statt Fehlermeldung: die Sektion blendet sich bei
				// leerem availableDomains ohnehin komplett aus (v-if="paywallDomains.length"),
				// ein Ladefehler soll die restliche Settings-Seite nicht stören.
				console.error('Failed to load paywall subscriptions:', e)
			}
		},

		credentialStatusLabel(entry) {
			if (!entry.credential) {
				return this.t('merlin', 'Not connected')
			}
			switch (entry.credential.status) {
			case 'ok':
				return this.t('merlin', 'Connected')
			case 'invalid_credentials':
				return this.t('merlin', 'Login failed – check your password')
			case 'login_flow_broken':
				return this.t('merlin', 'Login is temporarily unavailable')
			default:
				return this.t('merlin', 'Not checked yet')
			}
		},

		credentialStatusClass(entry) {
			if (!entry.credential) return ''
			return entry.credential.status === 'ok' ? 'credential-status--ok' : 'credential-status--error'
		},

		toggleShareForm(domain) {
			this.shareDomain = this.shareDomain === domain ? null : domain
			this.shareRecipient = ''
			this.credentialFormDomain = null
			this.credError = ''
			this.credNotice = ''
		},

		shareErrorText(reason) {
			switch (reason) {
			case 'not_found':
				return this.t('merlin', 'No account found with this username or email address.')
			case 'self':
				return this.t('merlin', 'This is your own account.')
			case 'exists':
				return this.t('merlin', 'You already share this subscription with that account.')
			case 'disabled':
				return this.t('merlin', 'Sharing subscriptions is turned off on this server.')
			default:
				return this.t('merlin', 'Could not share the subscription.')
			}
		},

		async addShare(domain) {
			this.credSaving = true
			this.credError = ''
			this.credNotice = ''
			try {
				await shareSiteCredential(domain, this.shareRecipient)
				this.shareDomain = null
				this.shareRecipient = ''
				await this.refreshCredentials()
			} catch (e) {
				this.credError = this.shareErrorText(e.response?.data?.reason)
			} finally {
				this.credSaving = false
			}
		},

		async removeShare(id) {
			this.credSaving = true
			this.credError = ''
			this.credNotice = ''
			try {
				await deleteSiteShare(id)
				await this.refreshCredentials()
			} catch (e) {
				this.credError = this.t('merlin', 'Could not remove the share.')
			} finally {
				this.credSaving = false
				this.fetchLoginCapableDomains()
			}
		},

		toggleCredentialForm(domain) {
			this.shareDomain = null
			if (this.credentialFormDomain === domain) {
				this.cancelCredentialForm()
				return
			}
			this.credentialFormDomain = domain
			this.credForm = { username: '', password: '' }
			this.credNotice = ''
		},

		cancelCredentialForm() {
			this.credentialFormDomain = null
			this.credForm = { username: '', password: '' }
		},

		async saveCredential(domain) {
			this.credSaving = true
			this.credError = ''
			this.credNotice = ''
			try {
				await saveSiteCredential(domain, this.credForm.username, this.credForm.password)
				this.credNotice = this.t('merlin', 'Connected. Merlin will use this login for {domain} from now on.', { domain })
				this.cancelCredentialForm()
				await this.refreshCredentials()
			} catch (e) {
				const data = e.response ? e.response.data : null
				this.credError = (data && data.message) || e.message || String(e)
			} finally {
				this.credSaving = false
				// Der Reader blendet „Bei Genios suchen“ je nach eigenem Login aus.
				this.fetchLoginCapableDomains()
			}
		},

		async removeCredential(domain) {
			this.credSaving = true
			this.credError = ''
			this.credNotice = ''
			try {
				await deleteSiteCredential(domain)
				this.credentials = this.credentials.filter(c => c.domain !== domain)
				this.shares = this.shares.filter(s => s.domain !== domain)
				if (this.shareDomain === domain) {
					this.shareDomain = null
				}
				this.credNotice = this.t('merlin', 'Login removed.')
			} catch (e) {
				const data = e.response ? e.response.data : null
				this.credError = (data && data.message) || e.message || String(e)
			} finally {
				this.credSaving = false
				// Der Reader blendet „Bei Genios suchen“ je nach eigenem Login aus.
				this.fetchLoginCapableDomains()
			}
		},
	},
}
</script>

<style scoped>
.settings-scroll {
  height: 100%;
  overflow-y: auto;
  padding: 32px 40px 48px;
  box-sizing: border-box;
}

.settings-page {
  max-width: 1160px;
  margin: 0 auto;
  display: grid;
  grid-template-columns: minmax(0, 1fr) 360px;
  column-gap: 32px;
  align-items: start;
}

@media (max-width: 1080px) {
  .settings-page { grid-template-columns: 1fr; }
}

/* Kopf und Tabs über beide Spalten, damit alle Tabs nebeneinander passen. */
.settings-page__top { grid-column: 1 / -1; min-width: 0; }
.settings-page__main { min-width: 0; }
/* Ohne Vorschau daneben (alle Tabs außer „Lesen“) die freie Spalte nutzen. */
.settings-page__main--wide { grid-column: 1 / -1; max-width: 760px; }

.settings-page__header { margin-bottom: 32px; }

.settings-page__title {
	font-size: 28px;
	font-weight: 700;
	margin: 0 0 8px;
	letter-spacing: -0.2px;
	color: var(--color-main-text);
}

.settings-page__subtitle {
	color: var(--color-text-lighter);
	font-size: 14px;
	margin: 0;
}

.settings-page__saved-pill {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	padding: 4px 10px;
	background: rgba(70, 186, 97, 0.12);
	color: var(--color-success-text, #2d7a3e);
	font-size: 12px;
	font-weight: 600;
	border-radius: 999px;
	margin-left: 12px;
	vertical-align: middle;
}

.fade-enter-active,
.fade-leave-active { transition: opacity 0.2s ease; }
.fade-enter-from,
.fade-leave-to { opacity: 0; }

/* ── Section ─────────────────────────────────── */
.section {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 24px 24px 16px;
	margin-bottom: 20px;
}

.section__head {
	display: flex;
	align-items: flex-start;
	gap: 12px;
	margin-bottom: 20px;
	padding-bottom: 16px;
	border-bottom: 1px solid var(--color-border);
}

.section__icon {
	width: 32px; height: 32px;
	border-radius: 8px;
	background: var(--color-primary-light, #e8f3fa);
	color: var(--color-primary, #0082c9);
	display: grid; place-items: center;
	flex-shrink: 0;
}

.section__title {
	font-size: 16px;
	font-weight: 600;
	margin: 0;
	line-height: 1.3;
	color: var(--color-main-text);
}

.section__desc {
	font-size: 13px;
	color: var(--color-text-lighter);
	margin: 2px 0 0;
}


/* ── Field ─────────────────────────────────────── */
.field {
	display: grid;
	grid-template-columns: 200px 1fr;
	gap: 20px;
	align-items: start;
	padding: 16px 0;
	border-bottom: 1px solid var(--color-border);
}
.field:last-child { border-bottom: none; }

.field__label {
	font-size: 14px;
	font-weight: 500;
	color: var(--color-main-text);
	padding-top: 6px;
}

.field__hint {
	font-size: 12px;
	color: var(--color-text-lighter);
	margin-top: 2px;
	font-weight: 400;
}

.field__control { min-width: 0; }

@media (max-width: 720px) {
	.field { grid-template-columns: 1fr; gap: 8px; }
	.settings-scroll { padding: 16px 16px 40px; }
	.settings-page__title { font-size: 22px; }
	.section { padding: 16px; }
}

/* ── Swatches ─────────────────────────────────── */
.swatch-group {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.swatch {
	border: 2px solid var(--color-border);
	border-radius: 10px;
	background: var(--color-main-background);
	padding: 12px;
	cursor: pointer;
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
	gap: 6px;
	min-width: 88px;
	font: inherit;
	color: inherit;
	position: relative;
	transition: border-color 0.15s ease, background 0.15s ease;
}
.swatch:hover {
	border-color: var(--color-border-dark, #dbdbdb);
	background: var(--color-background-hover);
}
.swatch.is-active {
	border-color: var(--color-primary, #0082c9);
	background: var(--color-primary-light, #e8f3fa);
}

.swatch__preview {
	width: 100%;
	height: 36px;
	border-radius: 6px;
	display: grid;
	place-items: center;
	overflow: hidden;
	font-weight: 600;
}

.swatch__label {
	font-size: 12px;
	font-weight: 500;
	color: var(--color-main-text);
}

.swatch__check {
	position: absolute;
	top: 6px; right: 6px;
	width: 18px; height: 18px;
	border-radius: 50%;
	background: var(--color-primary, #0082c9);
	color: white;
	display: grid; place-items: center;
	opacity: 0;
	transform: scale(0.8);
	transition: opacity 0.15s ease, transform 0.15s ease;
}
.swatch.is-active .swatch__check {
	opacity: 1;
	transform: scale(1);
}

/* Theme swatches */
.swatch--theme .swatch__preview {
	position: relative;
	border: 1px solid var(--color-border);
}
.swatch--theme.theme-light .swatch__preview {
	background: linear-gradient(180deg, #ffffff 0%, #f5f5f5 100%);
}
.swatch--theme.theme-dark .swatch__preview {
	background: linear-gradient(180deg, #2a2a2a 0%, #1e1e1e 100%);
}
.swatch--theme.theme-auto .swatch__preview {
	background: linear-gradient(90deg, #ffffff 50%, #1e1e1e 50%);
}
.swatch--theme.theme-sepia .swatch__preview {
	background: linear-gradient(180deg, #f4ecd8 0%, #e8d8b8 100%);
}
.swatch--theme .swatch__preview-dot {
	width: 10px; height: 10px;
	border-radius: 50%;
	background: var(--color-primary, #0082c9);
	position: absolute;
	bottom: 6px; left: 6px;
}

/* Font swatch */
.swatch--font .swatch__preview {
	background: var(--color-background-hover);
	font-size: 18px;
	color: var(--color-main-text);
}

/* Accent-color swatch */
.swatch--color {
	min-width: 44px;
	padding: 8px;
}
.swatch--color .swatch__preview {
	width: 28px;
	height: 28px;
	border-radius: 50%;
	border: 1px solid var(--color-border);
}

.swatch--color-custom {
	min-width: 44px;
	padding: 8px;
	cursor: pointer;
}
.swatch--color-custom .swatch__preview--custom {
	width: 28px;
	height: 28px;
	border-radius: 50%;
	border: 1px dashed var(--color-border-dark, #dbdbdb);
	background: var(--color-background-hover);
	position: relative;
	overflow: hidden;
}
.color-input {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	border: none;
	padding: 0;
	cursor: pointer;
	/* Browser-Farbpicker-Chrome ausblenden, nur die Farbfläche bleibt sichtbar */
	background: none;
}

/* Font-size swatch */
.swatch--size { min-width: 76px; }
.swatch--size .swatch__preview {
	background: var(--color-background-hover);
	color: var(--color-main-text);
	font-weight: 700;
	font-family: 'Lora', Georgia, serif;
}

/* ── Slider ───────────────────────────────────── */
.slider {
	display: flex;
	align-items: center;
	gap: 16px;
}

.slider__track-wrap {
	position: relative;
	flex: 1;
	height: 28px;
}

.slider__track {
	position: absolute;
	top: 50%;
	transform: translateY(-50%);
	left: 0; right: 0;
	height: 4px;
	background: var(--color-border);
	border-radius: 2px;
}

.slider__fill {
	position: absolute;
	top: 50%;
	transform: translateY(-50%);
	left: 0;
	height: 4px;
	background: var(--color-primary, #0082c9);
	border-radius: 2px;
	pointer-events: none;
}

.slider__input {
	position: absolute;
	inset: 0;
	width: 100%; height: 100%;
	opacity: 0;
	margin: 0;
	cursor: pointer;
}

.slider__thumb {
	position: absolute;
	top: 50%;
	width: 18px; height: 18px;
	border-radius: 50%;
	background: white;
	border: 2px solid var(--color-primary, #0082c9);
	transform: translate(-50%, -50%);
	pointer-events: none;
	box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15);
}

.slider__value {
	font-variant-numeric: tabular-nums;
	font-weight: 600;
	font-size: 14px;
	min-width: 48px;
	text-align: right;
	color: var(--color-main-text);
}

.slider__ticks {
	display: flex;
	justify-content: space-between;
	font-size: 11px;
	color: var(--color-text-lighter);
	margin-top: 4px;
	padding: 0 9px;
}

/* Font-size slider: "Default" (17px) liegt nicht in der Mitte der 12–28-Skala,
   darum werden die Ticks hier absolut positioniert statt gleichmäßig verteilt. */
.slider__ticks--positioned {
	position: relative;
	height: 14px;
	padding: 0;
}
.slider__ticks--positioned .slider__tick {
	position: absolute;
	top: 0;
	white-space: nowrap;
}
.slider__ticks--positioned .slider__tick--start { left: 0; }
.slider__ticks--positioned .slider__tick--end { right: 0; }
.slider__ticks--positioned .slider__tick--default { transform: translateX(-50%); }

/* ── Toggle ───────────────────────────────────── */
.toggle-row {
	display: flex;
	align-items: flex-start;
	gap: 16px;
	padding: 12px 0;
	border-bottom: 1px solid var(--color-border);
}
.toggle-row:last-child { border-bottom: none; }

.toggle-row__text { flex: 1; min-width: 0; }
.toggle-row__title {
	font-size: 14px;
	font-weight: 500;
	color: var(--color-main-text);
}
.toggle-row__hint {
	font-size: 12px;
	color: var(--color-text-lighter);
	margin-top: 2px;
}

.toggle {
	border: none;
	background: transparent;
	padding: 0;
	cursor: pointer;
	flex-shrink: 0;
}

.toggle__switch {
	display: inline-block;
	width: 36px;
	height: 20px;
	border-radius: 999px;
	background: var(--color-border-dark, #dbdbdb);
	position: relative;
	transition: background 0.2s ease;
}

.toggle__switch::after {
	content: "";
	position: absolute;
	top: 2px; left: 2px;
	width: 16px; height: 16px;
	border-radius: 50%;
	background: white;
	transition: transform 0.2s ease;
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.15);
}

.toggle.is-on .toggle__switch {
	background: var(--color-primary, #0082c9);
}
.toggle.is-on .toggle__switch::after {
	transform: translateX(16px);
}

/* ── Segmented ────────────────────────────────── */
.segmented {
	display: inline-flex;
	background: var(--color-background-hover);
	border-radius: 999px;
	padding: 3px;
	gap: 2px;
}

/* Löschfrist: sechs Optionen, auf schmalen Bildschirmen umbrechen statt die
   Seite seitlich scrollen zu lassen. */
.segmented--wrap {
	flex-wrap: wrap;
	border-radius: 16px;
}

.segmented__item:disabled {
	opacity: 0.4;
	cursor: not-allowed;
}

/* ── Löschfrist: freie Eingabe ───────────────────────────── */
.retention-custom {
	display: flex;
	align-items: center;
	gap: 10px;
	margin-top: 10px;
	font-size: 13px;
	color: var(--color-text-maxcontrast);
}
.retention-custom__input {
	width: 110px;
	padding: 6px 10px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-family: inherit;
	box-sizing: border-box;
	outline: none;
	transition: border-color 0.15s;
}
.retention-custom__input:focus {
	border-color: var(--color-primary, #0082c9);
}
.retention-custom__message {
	margin-top: 6px;
	font-size: 12px;
	color: var(--color-text-maxcontrast);
}

.segmented__item {
	border: none;
	background: transparent;
	padding: 6px 14px;
	border-radius: 999px;
	cursor: pointer;
	color: var(--color-text-lighter);
	font-size: 13px;
	font-weight: 500;
	transition: background 0.15s ease, color 0.15s ease;
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
.segmented__item:hover { color: var(--color-main-text); }
.segmented__item.is-active {
	background: var(--color-main-background);
	color: var(--color-main-text);
	box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}

/* ── Footer ───────────────────────────────────── */
.settings-page__footer {
	display: flex;
	align-items: center;
	gap: 12px;
	padding-top: 16px;
	margin-top: 8px;
	color: var(--color-text-lighter);
	font-size: 13px;
}

.settings-page__footer-note { margin-left: auto; }

.btn {
	font: inherit;
	padding: 8px 16px;
	border-radius: 999px;
	border: 1px solid transparent;
	cursor: pointer;
	display: inline-flex;
	align-items: center;
	gap: 6px;
	font-weight: 500;
	transition: background 0.15s ease, color 0.15s ease;
}

.btn--ghost {
	background: transparent;
	color: var(--color-text-lighter);
}
.btn--ghost:hover {
	color: var(--color-main-text);
	background: var(--color-background-hover);
}


/* ── Tag toggle (excludedTagIds) ──────────────────────────── */
.tag-toggle-group {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

.tag-toggle {
	display: inline-flex;
	align-items: center;
	gap: 6px;
	height: 30px;
	padding: 0 10px;
	border-radius: 999px;
	border: 1px solid var(--color-border);
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-family: inherit;
	cursor: pointer;
	transition: opacity 0.15s ease, border-color 0.15s ease;
}

.tag-toggle__dot {
	width: 8px;
	height: 8px;
	border-radius: 50%;
	flex-shrink: 0;
}

/* Ausgeschlossene Tags werden abgedunkelt dargestellt, analog zum "ausgegraut"
   wirkenden Zustand im TagFilterSheet auf iOS/Android. */
.tag-toggle.is-excluded {
	opacity: 0.5;
	border-color: var(--color-error, #d23232);
	text-decoration: line-through;
}

/* ── About links ─────────────────────────────────────────── */
.about-links {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
	padding: 16px 0 0;
}

.about-links__link {
	font-size: 13px;
	font-weight: 500;
	color: var(--color-primary, #0082c9);
	text-decoration: none;
}
.about-links__link:hover {
	text-decoration: underline;
}

.about-links__link:not(:last-child)::after {
	content: "·";
	margin-left: 8px;
	color: var(--color-text-lighter);
	font-weight: 400;
}

/* ── Paywall subscriptions ───────────────────────────────── */
.credential-alert {
	display: flex;
	align-items: center;
	gap: 10px;
	padding: 8px 12px;
	border-radius: 8px;
	margin-bottom: 12px;
	font-size: 13px;
}

.credential-alert--error {
	background: rgba(210, 50, 50, 0.10);
	color: var(--color-error, #d23232);
}

.credential-alert--ok {
	background: rgba(70, 186, 97, 0.12);
	color: var(--color-success, #46ba61);
}

.credential-alert__dismiss {
	margin-left: auto;
	background: transparent;
	border: none;
	color: inherit;
	cursor: pointer;
	padding: 2px;
	display: flex;
}

.credential-row {
	padding: 14px 0;
	border-bottom: 1px solid var(--color-border);
}
.credential-row:first-of-type { padding-top: 0; }
.credential-row:last-child { border-bottom: none; }

.credential-row__head {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 10px 16px;
}
.credential-row__name {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 6px 10px;
}
.credential-row__domain {
	font-size: 14px;
	font-weight: 600;
	color: var(--color-main-text);
}
.credential-row__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 6px;
}

.credential-status {
	padding: 2px 8px;
	border-radius: 999px;
	background: var(--color-background-hover);
	color: var(--color-text-lighter);
	font-size: 12px;
}
.credential-status--ok {
	background: rgba(70, 186, 97, 0.14);
	color: var(--color-success-text, #2d7a3e);
}
.credential-status--error {
	background: rgba(210, 50, 50, 0.10);
	color: var(--color-error-text, #c02020);
}

/* Zwei Klassen: sonst gewinnt die Knopf-Grundregel von Nextcloud. */
.credential-row .pill-btn {
	min-height: 32px;
	margin: 0;
	padding: 0 14px;
	border: 1px solid var(--color-border);
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-weight: 500;
	cursor: pointer;
}
.credential-row .pill-btn:hover:not(:disabled) { background: var(--color-background-hover); }
.credential-row .pill-btn:disabled { opacity: 0.5; cursor: default; }
.credential-row .pill-btn--danger { color: var(--color-error-text, #c02020); }
.credential-row .pill-btn--primary {
	border-color: transparent;
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-element-text, #fff);
}
.credential-row .pill-btn--primary:hover:not(:disabled) { background: var(--color-primary-element-hover, #006aa3); }

.share-line {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	margin-top: 10px;
	font-size: 13px;
	overflow-wrap: anywhere;
}
.share-line--chips { justify-content: flex-start; }
.share-line__label { color: var(--color-text-lighter); }
.share-line__unusable { color: var(--color-error-text, #c02020); }

.share-chip {
	display: inline-flex;
	align-items: center;
	gap: 4px;
	padding: 2px 4px 2px 10px;
	border-radius: 999px;
	background: var(--color-background-hover);
}
.credential-row .share-chip__remove {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 24px;
	height: 24px;
	min-height: 24px;
	margin: 0;
	padding: 0;
	border: none;
	border-radius: 50%;
	background: transparent;
	color: var(--color-text-lighter);
	cursor: pointer;
}
.credential-row .share-chip__remove:hover:not(:disabled) {
	background: var(--color-background-dark);
	color: var(--color-main-text);
}

.credential-form {
	display: flex;
	flex-direction: column;
	gap: 4px;
	margin-top: 12px;
	padding: 14px 16px 16px;
	border-radius: var(--border-radius-large, 12px);
	background: var(--color-background-hover);
}

.credential-form__inline {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 8px;
}
.credential-form__inline input { flex: 1 1 220px; min-width: 0; margin: 0; }

.credential-form__hint {
	margin: 8px 0 0;
	font-size: 12px;
	color: var(--color-text-lighter);
}

.credential-form > input { max-width: 360px; }
.credential-form label {
	font-size: 12px;
	font-weight: 600;
	color: var(--color-text-lighter);
}
.credential-form input + label { margin-top: 8px; }

.credential-form input {
	padding: 8px 12px;
	border: 1px solid var(--color-border);
	border-radius: 8px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font: inherit;
	box-sizing: border-box;
}
.credential-form input:focus {
	outline: none;
	border-color: var(--color-primary, #0082c9);
}

.credential-form__actions {
	display: flex;
	gap: 8px;
	margin-top: 12px;
}

.btn--ghost:disabled {
	opacity: 0.5;
	cursor: default;
}
</style>
