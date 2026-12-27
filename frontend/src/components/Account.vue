<!--
	Konto im Standalone-Server: Profil, API-Tokens der Apps und Erweiterungen,
	Zugangsdaten zum Eintragen, Sprache. In Nextcloud gibt es die Ansicht nicht
	(Konto und App-Passwörter verwaltet Nextcloud selbst). Die Profilangaben
	kommen als Startwert 'account' vom Server (Controller\AppController).
-->
<template>
	<div class="account-scroll">
		<div class="account">
			<h2 class="account__title">{{ t('merlin', 'Account') }}</h2>
			<p class="account__subtitle">{{ t('merlin', 'Your profile and the apps that access your reading list.') }}</p>

			<section class="card profile">
				<span class="profile__avatar" aria-hidden="true">{{ account.username.slice(0, 1).toUpperCase() }}</span>
				<div class="grow">
					<strong>{{ account.username }}</strong>
					<small>{{ account.email }}</small>
				</div>
				<span v-if="account.isAdmin" class="pill">{{ t('merlin', 'Administrator') }}</span>
				<NcButton v-if="account.userAdminUrl" :href="account.userAdminUrl">
					<template #icon><AccountMultipleOutline :size="20" /></template>
					{{ t('merlin', 'Manage users') }}
				</NcButton>
				<NcButton :href="account.logoutUrl">
					<template #icon><Logout :size="20" /></template>
					{{ t('merlin', 'Log out') }}
				</NcButton>
			</section>

			<section class="card">
				<header class="card__head">
					<span class="icon"><Cellphone :size="18" /></span>
					<div>
						<h3>{{ t('merlin', 'Apps & devices') }}</h3>
						<p>{{ t('merlin', 'Every app gets its own token that you can revoke separately.') }}</p>
					</div>
				</header>

				<ul>
					<li v-for="token in tokens" :key="token.id" class="device">
						<span class="icon"><component :is="deviceIcon(token.name)" :size="18" /></span>
						<div class="grow">
							<strong>{{ token.name }}</strong>
							<small>{{ t('merlin', 'Created on {date}', { date: formatDate(token.createdAt) }) }} · {{ lastUsed(token) }}</small>
						</div>
						<NcButton variant="tertiary" class="device__revoke" @click="revoke(token)">
							{{ t('merlin', 'Revoke') }}
						</NcButton>
					</li>
				</ul>

				<form class="create" @submit.prevent="create">
					<label for="account-token-name">{{ t('merlin', 'Connect a new device') }}</label>
					<div class="create__row">
						<input id="account-token-name"
							v-model.trim="name"
							type="text"
							required
							:placeholder="t('merlin', 'Device name, e.g. Pixel 9')">
						<NcButton variant="primary" type="submit" :disabled="creating">
							<template #icon><Key :size="20" /></template>
							{{ t('merlin', 'Create token') }}
						</NcButton>
					</div>
				</form>

				<div v-if="created" class="token" role="status">
					<strong><Check :size="18" /> {{ t('merlin', 'Token for “{name}” created', { name: created.name }, undefined, { escape: false }) }}</strong>
					<p>{{ t('merlin', 'Copy it now. It is shown only this once.') }}</p>
					<div class="copy">
						<code>{{ created.plainText }}</code>
						<NcButton variant="primary" @click="copy(created.plainText)">
							<template #icon><ContentCopy :size="20" /></template>
							{{ t('merlin', 'Copy') }}
						</NcButton>
					</div>
				</div>
			</section>

			<section class="card">
				<header class="card__head">
					<span class="icon"><Web :size="18" /></span>
					<div>
						<h3>{{ t('merlin', 'Sign-in details for the apps') }}</h3>
						<p>{{ t('merlin', 'Enter these in the app or extension: server address, username and a token instead of your password.') }}</p>
					</div>
				</header>

				<div v-for="row in connection" :key="row.label" class="field">
					<span class="field__label">{{ row.label }}</span>
					<div class="copy">
						<code>{{ row.value }}</code>
						<NcButton variant="tertiary" :aria-label="t('merlin', 'Copy')" :title="t('merlin', 'Copy')" @click="copy(row.value)">
							<template #icon><ContentCopy :size="18" /></template>
						</NcButton>
					</div>
				</div>
			</section>

			<section class="card">
				<header class="card__head">
					<span class="icon"><LockOutline :size="18" /></span>
					<div>
						<h3>{{ t('merlin', 'Password') }}</h3>
						<p>{{ t('merlin', 'Changing it signs you out in all other browsers.') }}</p>
					</div>
				</header>

				<form class="create secure" @submit.prevent="changePassword">
					<label for="account-current-password">{{ t('merlin', 'Current password') }}</label>
					<input id="account-current-password" v-model="password.current" type="password" required autocomplete="current-password">
					<label for="account-new-password">{{ t('merlin', 'New password (at least 8 characters)') }}</label>
					<input id="account-new-password" v-model="password.next" type="password" required minlength="8" autocomplete="new-password">
					<NcCheckboxRadioSwitch v-model="password.revokeTokens">
						{{ t('merlin', 'Also sign out all apps and extensions') }}
					</NcCheckboxRadioSwitch>
					<NcButton variant="primary" type="submit" :disabled="busy">
						{{ t('merlin', 'Change password') }}
					</NcButton>
				</form>
			</section>

			<section class="card">
				<header class="card__head">
					<span class="icon icon--danger"><TrashCanOutline :size="18" /></span>
					<div>
						<h3>{{ t('merlin', 'Delete account') }}</h3>
						<p>{{ t('merlin', 'Removes your account with all articles, highlights, comments, share links and files. This cannot be undone.') }}</p>
					</div>
				</header>

				<form class="create secure" @submit.prevent="deleteAccount">
					<label for="account-delete-password">{{ t('merlin', 'Current password') }}</label>
					<input id="account-delete-password" v-model="deletePassword" type="password" required autocomplete="current-password">
					<NcButton variant="error" type="submit" class="delete-button" :disabled="busy">
						<template #icon><TrashCanOutline :size="20" /></template>
						{{ t('merlin', 'Delete account') }}
					</NcButton>
				</form>
			</section>

			<p class="account__footer">
				<a v-for="language in languages"
					:key="language.code"
					:href="language.href"
					:class="{ active: language.code === locale }">{{ language.name }}</a>
				<a href="https://github.com/dexxes/merlin-nextcloud" target="_blank" rel="noopener noreferrer">{{ t('merlin', 'Source code on GitHub') }}</a>
			</p>
		</div>
	</div>
</template>

<script>
import { markRaw } from 'vue'
import { NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import AccountMultipleOutline from 'vue-material-design-icons/AccountMultipleOutline.vue'
import Cellphone from 'vue-material-design-icons/Cellphone.vue'
import Check from 'vue-material-design-icons/Check.vue'
import ContentCopy from 'vue-material-design-icons/ContentCopy.vue'
import Devices from 'vue-material-design-icons/Devices.vue'
import EmailOutline from 'vue-material-design-icons/EmailOutline.vue'
import Key from 'vue-material-design-icons/Key.vue'
import LockOutline from 'vue-material-design-icons/LockOutline.vue'
import Logout from 'vue-material-design-icons/Logout.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import Web from 'vue-material-design-icons/Web.vue'
import { http, appUrl, loadState, showError, showSuccess } from '../platform/index.js'

// Das Token kennt nur seinen Namen, die Art des Geräts wird daraus geraten.
const DEVICE_ICONS = [
	[/thunderbird|mail/i, markRaw(EmailOutline)],
	[/firefox|chrom|edge|safari|browser|extension|erweiterung/i, markRaw(Web)],
	[/iphone|ipad|ios|android|pixel|phone|handy|tablet|galaxy/i, markRaw(Cellphone)],
]

export default {
	name: 'Account',

	components: { NcButton, NcCheckboxRadioSwitch, AccountMultipleOutline, Cellphone, Check, ContentCopy, Key, LockOutline, Logout, TrashCanOutline, Web },

	data() {
		return {
			account: loadState('account'),
			tokens: [],
			name: '',
			creating: false,
			created: null,
			password: { current: '', next: '', revokeTokens: false },
			deletePassword: '',
			busy: false,
			locale: (document.documentElement.lang || 'en').slice(0, 2),
		}
	},

	computed: {
		connection() {
			return [
				{ label: this.t('merlin', 'Server address'), value: window.location.origin + appUrl('') },
				{ label: this.t('merlin', 'Username'), value: this.account.username },
			]
		},
		languages() {
			const back = encodeURIComponent('/account')
			return [['de', 'Deutsch'], ['en', 'English']]
				.map(([code, name]) => ({ code, name, href: appUrl(`/lang/${code}?return=${back}`) }))
		},
	},

	mounted() {
		this.loadTokens()
	},

	methods: {
		async loadTokens() {
			try {
				this.tokens = (await http.get(appUrl('/account/tokens'))).data
			} catch (error) {
				console.error('Failed to load tokens:', error)
				showError(this.t('merlin', 'Could not load your devices'))
			}
		},

		async create() {
			if (!this.name || this.creating) return
			this.creating = true
			try {
				this.created = (await http.post(appUrl('/account/tokens'), { name: this.name })).data
				this.name = ''
				await this.loadTokens()
			} catch (error) {
				console.error('Failed to create token:', error)
				showError(this.t('merlin', 'Could not create the token'))
			} finally {
				this.creating = false
			}
		},

		async revoke(token) {
			try {
				await http.delete(appUrl(`/account/tokens/${token.id}`))
				if (this.created?.id === token.id) this.created = null
				await this.loadTokens()
			} catch (error) {
				console.error('Failed to revoke token:', error)
				showError(this.t('merlin', 'Could not revoke the token'))
			}
		},

		async changePassword() {
			if (this.busy) return
			this.busy = true
			try {
				await http.put(appUrl('/account/password'), {
					currentPassword: this.password.current,
					newPassword: this.password.next,
					revokeTokens: this.password.revokeTokens,
				})
				this.password = { current: '', next: '', revokeTokens: false }
				this.created = null
				showSuccess(this.t('merlin', 'Password changed'))
				await this.loadTokens()
			} catch (error) {
				console.error('Failed to change password:', error)
				showError(this.secureError(error, this.t('merlin', 'Could not change the password')))
			} finally {
				this.busy = false
			}
		},

		async deleteAccount() {
			if (this.busy) return
			if (!window.confirm(this.t('merlin', 'Really delete your account “{name}” and everything in it?', { name: this.account.username }, undefined, { escape: false }))) return
			this.busy = true
			try {
				await http.delete(appUrl('/account'), { data: { password: this.deletePassword } })
				window.location.href = appUrl('/login')
			} catch (error) {
				console.error('Failed to delete account:', error)
				showError(this.secureError(error, this.t('merlin', 'Could not delete the account')))
				this.busy = false
			}
		},

		secureError(error, fallback) {
			const code = error?.response?.data?.error
			if (code === 'wrong password') return this.t('merlin', 'The current password is wrong')
			if (code === 'last admin') return this.t('merlin', 'You are the only administrator. Make someone else an administrator first.')
			if (error?.response?.status === 429) return this.t('merlin', 'Too many attempts. Try again later.')
			return fallback
		},

		async copy(text) {
			try {
				await navigator.clipboard.writeText(text)
				showSuccess(this.t('merlin', 'Copied'))
			} catch {
				// Ohne HTTPS gibt es keine Zwischenablage.
				showError(this.t('merlin', 'Could not copy. Select the text and copy it yourself.'))
			}
		},

		deviceIcon(name) {
			return DEVICE_ICONS.find(([pattern]) => pattern.test(name))?.[1] ?? markRaw(Devices)
		},

		formatDate(value) {
			return new Date(value).toLocaleDateString(this.locale, { dateStyle: 'long' })
		},

		lastUsed(token) {
			if (!token.lastUsedAt) return this.t('merlin', 'never used')
			const date = new Date(token.lastUsedAt).toLocaleString(this.locale, { dateStyle: 'medium', timeStyle: 'short' })
			return this.t('merlin', 'last used {date}', { date })
		},
	},
}
</script>

<style scoped>
.account-scroll {
	height: 100%;
	overflow-y: auto;
	padding: 32px 40px 48px;
	box-sizing: border-box;
}
.account { max-width: 760px; margin: 0 auto; }
.account__title { font-size: 28px; font-weight: 700; margin: 0 0 8px; letter-spacing: -0.2px; }
.account__subtitle { color: var(--color-text-lighter); font-size: 14px; margin: 0 0 28px; }

.card {
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 24px;
	margin-bottom: 20px;
}
.card__head { display: flex; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid var(--color-border); }
.card__head h3 { font-size: 16px; font-weight: 600; line-height: 1.3; margin: 0; }
.card__head p { font-size: 13px; color: var(--color-text-lighter); margin: 2px 0 0; }

.icon {
	width: 32px;
	height: 32px;
	flex-shrink: 0;
	display: grid;
	place-items: center;
	border-radius: 8px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element);
}
.grow { flex: 1; min-width: 0; overflow-wrap: anywhere; }
.grow strong { display: block; font-weight: 600; }
.grow small { display: block; font-size: 13px; color: var(--color-text-lighter); }

.profile { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 16px; }
.profile__avatar {
	width: 52px;
	height: 52px;
	flex-shrink: 0;
	display: grid;
	place-items: center;
	border-radius: 50%;
	background: var(--color-primary-element);
	color: var(--color-primary-element-text);
	font-size: 22px;
	font-weight: 700;
}
.pill {
	font-size: 12px;
	font-weight: 600;
	padding: 3px 10px;
	border-radius: 999px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}

.card ul { list-style: none; margin: 0; padding: 0; }
.device { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-bottom: 1px solid var(--color-border); }
.device__revoke { color: var(--color-error-text) !important; }

.create { padding-top: 18px; }
.create label { display: block; font-size: 14px; font-weight: 500; margin-bottom: 6px; }
.create__row { display: flex; gap: 8px; align-items: center; }
.create__row input { flex: 1; min-width: 0; margin: 0; }

.secure { display: flex; flex-direction: column; align-items: flex-start; }
.create.secure label { margin: 0 0 6px; }
.secure input { width: 100%; max-width: 360px; margin: 0 0 14px; }
/* Ohne eigene Farbe steht im Standalone-Theme dunkelrote Schrift auf Rot. */
.delete-button { color: #fff !important; }
.icon--danger { background: rgba(219, 61, 61, 0.12); color: var(--color-error-text); }

.token {
	margin-top: 16px;
	padding: 14px 16px;
	border-radius: var(--border-radius-large, 10px);
	background: rgba(70, 186, 97, 0.12);
}
.token strong { display: flex; gap: 8px; align-items: center; color: var(--color-success-text); }
.token p { font-size: 13px; color: var(--color-text-lighter); margin: 2px 0 10px; }

.copy { display: flex; align-items: center; gap: 8px; min-width: 0; }
.copy code {
	flex: 1;
	min-width: 0;
	padding: 6px 12px;
	overflow-wrap: anywhere;
	user-select: all;
	font-family: ui-monospace, monospace;
	font-size: 13px;
	background: var(--color-main-background);
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-element, 8px);
}

.field { display: grid; grid-template-columns: 200px minmax(0, 1fr); gap: 20px; align-items: center; padding-top: 14px; }
.field__label { font-size: 14px; font-weight: 500; }

.account__footer { display: flex; flex-wrap: wrap; gap: 8px 20px; justify-content: center; font-size: 13px; color: var(--color-text-lighter); }
.account__footer a:hover { text-decoration: underline; }
.account__footer a.active { font-weight: 700; color: var(--color-main-text); }

@media (max-width: 720px) {
	.account-scroll { padding: 56px 14px 32px; }
	.account__title { font-size: 22px; }
	.card { padding: 16px; }
	.device { flex-wrap: wrap; row-gap: 4px; }
	.device .grow { flex-basis: calc(100% - 46px); }
	.device__revoke { margin-inline-start: 34px; }
	.create__row { flex-direction: column; align-items: stretch; }
	.create__row input { flex: none; width: 100%; }
	.create__row :deep(.button-vue) { width: 100%; }
	.copy { flex-wrap: wrap; }
	.field { grid-template-columns: 1fr; gap: 4px; }
}
</style>
