<!--
	Benutzerverwaltung im Standalone-Server (in Nextcloud Sache von Nextcloud):
	offene Registrierung, Konten anlegen, deaktivieren und löschen.
-->
<template>
	<div class="users">
		<section class="card registration">
			<div class="grow">
				<NcCheckboxRadioSwitch type="switch"
					:model-value="allowSelfRegistration"
					:disabled="!admin.mailAvailable || admin.inviteRequired"
					@update:model-value="setRegistration">
					{{ t('merlin', 'Open registration') }}
				</NcCheckboxRadioSwitch>
				<p>{{ t('merlin', 'New accounts only become active after the confirmation link sent by email.') }}</p>
				<p v-if="admin.inviteRequired">{{ t('merlin', 'Invitation passwords are set: only people who know one of them can register. This switch has no effect then.') }}</p>
				<p v-if="!admin.mailAvailable">{{ t('merlin', 'Open registration needs outgoing email for the confirmation link. Set up SMTP (mail.smtp in config.php, MERLIN_SMTP_HOST in the Docker image).') }}</p>
			</div>
		</section>

		<section class="card">
			<header class="card__head">
				<div class="grow">
					<h3>{{ t('merlin', 'Users') }}</h3>
					<p>{{ summary }}</p>
				</div>
				<NcButton v-if="!form" variant="primary" @click="openForm">
					<template #icon><Plus :size="20" /></template>
					{{ t('merlin', 'Add user') }}
				</NcButton>
			</header>

			<form v-if="form" class="create" @submit.prevent="create">
				<label>{{ t('merlin', 'Username') }}
					<input v-model.trim="form.username" type="text" required autocomplete="off">
				</label>
				<label>{{ t('merlin', 'Email') }}
					<input v-model.trim="form.email" type="email" required autocomplete="off">
				</label>
				<label>{{ t('merlin', 'Initial password (at least 8 characters)') }}
					<input v-model="form.password" type="password" required minlength="8" autocomplete="new-password">
				</label>
				<label>{{ t('merlin', 'Role') }}
					<select v-model="form.role">
						<option value="user">{{ t('merlin', 'User') }}</option>
						<option value="admin">{{ t('merlin', 'Administrator') }}</option>
					</select>
				</label>
				<div class="create__actions">
					<NcButton @click="form = null">{{ t('merlin', 'Cancel') }}</NcButton>
					<NcButton variant="primary" type="submit" :disabled="busy">{{ t('merlin', 'Create') }}</NcButton>
				</div>
			</form>

			<ul>
				<li v-for="user in users" :key="user.id" :class="['user', { 'user--off': !user.isActive }]">
					<span class="user__avatar" aria-hidden="true">{{ user.username.slice(0, 1).toUpperCase() }}</span>
					<div class="grow user__name">
						<strong>{{ user.username }}</strong>
						<small>{{ user.email }}</small>
					</div>
					<span :class="['pill', { 'pill--grey': user.role !== 'admin' }]">
						{{ user.role === 'admin' ? t('merlin', 'Administrator') : t('merlin', 'User') }}
					</span>
					<span class="user__state">{{ user.isActive ? t('merlin', 'active') : t('merlin', 'deactivated') }}</span>
					<div class="user__actions">
						<span v-if="user.id === admin.userId" class="user__self">{{ t('merlin', 'This is you') }}</span>
						<template v-else>
							<NcButton @click="toggle(user)">
								<template #icon>
									<Pause v-if="user.isActive" :size="20" />
									<Play v-else :size="20" />
								</template>
								{{ user.isActive ? t('merlin', 'Deactivate') : t('merlin', 'Activate') }}
							</NcButton>
							<NcButton variant="tertiary"
								class="user__delete"
								:aria-label="t('merlin', 'Delete')"
								:title="t('merlin', 'Delete')"
								@click="remove(user)">
								<template #icon><TrashCanOutline :size="20" /></template>
							</NcButton>
						</template>
					</div>
				</li>
			</ul>
		</section>
	</div>
</template>

<script>
import { NcButton, NcCheckboxRadioSwitch } from '@nextcloud/vue'
import Pause from 'vue-material-design-icons/Pause.vue'
import Play from 'vue-material-design-icons/Play.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import TrashCanOutline from 'vue-material-design-icons/TrashCanOutline.vue'
import { http, appUrl, loadState, showError } from '../../platform/index.js'

export default {
	name: 'AdminUsers',

	components: { NcButton, NcCheckboxRadioSwitch, Pause, Play, Plus, TrashCanOutline },

	data() {
		return {
			admin: loadState('admin'),
			users: [],
			allowSelfRegistration: false,
			form: null,
			busy: false,
		}
	},

	computed: {
		invalidUsername() {
			return this.t('merlin', 'Usernames can have up to 64 characters: letters, digits, spaces and . _ - @')
		},
		summary() {
			const off = this.users.filter((user) => !user.isActive).length
			const total = this.n('merlin', '%n account', '%n accounts', this.users.length)
			return off ? `${total}, ${this.n('merlin', '%n deactivated', '%n deactivated', off)}` : total
		},
	},

	mounted() {
		this.load()
	},

	methods: {
		async load() {
			try {
				const [users, settings] = await Promise.all([
					http.get(appUrl('/admin/users')),
					http.get(appUrl('/admin/settings')),
				])
				this.users = users.data
				this.allowSelfRegistration = Boolean(settings.data.allowSelfRegistration)
			} catch (error) {
				console.error('Failed to load users:', error)
				showError(this.t('merlin', 'Could not load the users'))
			}
		},

		// Jede Änderung: Anfrage, bei Fehler melden, Liste neu laden.
		async change(request) {
			this.busy = true
			try {
				await request()
				return true
			} catch (error) {
				console.error('Admin request failed:', error)
				showError(this.errorText(error?.response?.data?.error))
				return false
			} finally {
				this.busy = false
				await this.load()
			}
		},

		errorText(code) {
			if (code === 'username already taken') return this.t('merlin', 'This username is already taken')
			if (code === 'invalid username') return this.invalidUsername
			if (code === 'email already in use') return this.t('merlin', 'This email address is already in use')
			if (code?.includes('last remaining admin')) return this.t('merlin', 'The last administrator cannot be deactivated or deleted')
			return this.t('merlin', 'Could not save the change')
		},

		openForm() {
			this.form = { username: '', email: '', password: '', role: 'user' }
		},

		async create() {
			if (await this.change(() => http.post(appUrl('/admin/users'), this.form))) {
				this.form = null
			}
		},

		toggle(user) {
			return this.change(() => http.put(appUrl(`/admin/users/${user.id}`), { isActive: !user.isActive }))
		},

		remove(user) {
			if (!window.confirm(this.t('merlin', 'Really delete “{name}”? All their articles will be lost.', { name: user.username }, undefined, { escape: false }))) return
			return this.change(() => http.delete(appUrl(`/admin/users/${user.id}`)))
		},

		setRegistration(value) {
			return this.change(() => http.put(appUrl('/admin/settings'), { allowSelfRegistration: value }))
		},
	},
}
</script>

<style scoped>
.card {
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius-large, 12px);
	padding: 24px;
	margin-bottom: 20px;
}
.grow { flex: 1; min-width: 0; }
.registration p { font-size: 13px; color: var(--color-text-lighter); margin: 2px 0 0; }
.card__head { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding-bottom: 16px; border-bottom: 1px solid var(--color-border); }
.card__head h3 { font-size: 16px; font-weight: 600; line-height: 1.3; margin: 0; }
.card__head p { font-size: 13px; color: var(--color-text-lighter); margin: 2px 0 0; }

.create { display: grid; grid-template-columns: 1fr 1fr; gap: 14px 16px; padding: 18px 0; border-bottom: 1px solid var(--color-border); }
.create label { font-size: 14px; font-weight: 500; }
.create input, .create select { display: block; width: 100%; margin: 6px 0 0; }
.create__actions { grid-column: 1 / -1; display: flex; justify-content: flex-end; gap: 8px; }

ul { list-style: none; margin: 0; padding: 0; }
.user {
	display: grid;
	grid-template-columns: 36px minmax(0, 1fr) 120px 100px minmax(190px, auto);
	gap: 14px;
	align-items: center;
	padding: 12px 0;
	border-bottom: 1px solid var(--color-border);
}
.user:last-child { border-bottom: 0; padding-bottom: 0; }
.user__avatar {
	width: 36px;
	height: 36px;
	display: grid;
	place-items: center;
	border-radius: 50%;
	font-weight: 700;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element);
}
.user__name { min-width: 0; overflow-wrap: anywhere; }
.user__name strong { display: block; font-weight: 600; }
.user__name small { display: block; font-size: 13px; color: var(--color-text-lighter); }
.user--off .user__avatar, .user--off .user__name { opacity: 0.55; }
.pill {
	justify-self: start;
	font-size: 12px;
	font-weight: 600;
	padding: 3px 10px;
	border-radius: 999px;
	background: var(--color-primary-element-light);
	color: var(--color-primary-element-light-text);
}
.pill--grey { background: var(--color-background-hover); color: var(--color-text-lighter); }
.user__state { font-size: 13px; color: var(--color-text-lighter); }
.user__state::before {
	content: "";
	display: inline-block;
	width: 8px;
	height: 8px;
	margin-inline-end: 6px;
	border-radius: 50%;
	background: var(--color-success);
}
.user--off .user__state::before { background: var(--color-border-dark); }
.user__actions { display: flex; justify-content: flex-end; align-items: center; gap: 4px; }
.user__delete { color: var(--color-error-text) !important; }
.user__self { font-size: 13px; color: var(--color-text-lighter); }

@media (max-width: 720px) {
	.card { padding: 16px; }
	.create { grid-template-columns: 1fr; }
	.user { grid-template-columns: 36px minmax(0, 1fr) auto; row-gap: 8px; }
	.user__state { grid-column: 2; }
	.pill { grid-column: 3; grid-row: 1; }
	.user__actions { grid-column: 2 / -1; justify-content: flex-start; }
}
</style>
