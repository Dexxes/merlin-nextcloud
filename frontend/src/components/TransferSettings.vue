<template>
	<div class="transfer">
		<section class="transfer__block">
			<h3 class="transfer__title">{{ t('merlin', 'Import') }}</h3>
			<p class="transfer__hint">
				{{ t('merlin', 'Choose an export file. The service is recognised from the file; articles you already saved are skipped.') }}
				{{ importNames }}
			</p>

			<label v-if="step === 'choose' || step === 'done'" class="transfer__button transfer__button--primary">
				{{ t('merlin', 'Choose file') }}
				<input
					type="file"
					class="transfer__file"
					:accept="accept"
					@change="chooseFile">
			</label>

			<div v-if="error" class="transfer__alert" role="alert">{{ error }}</div>

			<template v-if="step === 'preview'">
				<dl class="transfer__summary">
					<div v-for="row in previewRows" :key="row.label" class="transfer__row">
						<dt>{{ row.label }}</dt>
						<dd>{{ row.value }}</dd>
					</div>
				</dl>
				<p v-if="preview.withoutContent" class="transfer__hint">
					{{ t('merlin', 'For articles without text, Merlin fetches the web pages after the import. Keep this page open until it has finished.') }}
				</p>
				<p v-if="preview.format === 'wallabag'" class="transfer__hint">
					{{ t('merlin', 'Images that Wallabag stored on its own server disappear when you shut that server down.') }}
				</p>
				<div class="transfer__actions">
					<button type="button" class="transfer__button transfer__button--primary" @click="startImport">
						{{ t('merlin', 'Start import') }}
					</button>
					<button type="button" class="transfer__button" @click="cancel">
						{{ t('merlin', 'Cancel') }}
					</button>
				</div>
			</template>

			<div v-if="busyLabel" class="transfer__progress" role="status">
				<span>{{ busyLabel }}</span>
				<progress :value="progress" max="100" />
				<button v-if="step === 'fetching'" type="button" class="transfer__button" @click="stopped = true">
					{{ t('merlin', 'Stop') }}
				</button>
			</div>

			<ul v-if="step === 'done'" class="transfer__result" role="status">
				<li>{{ t('merlin', 'Imported: {count}', { count: result.imported }) }}</li>
				<li v-if="result.skipped">{{ t('merlin', 'Already saved: {count}', { count: result.skipped }) }}</li>
				<li v-if="result.failed">{{ t('merlin', 'Not imported: {count}', { count: result.failed }) }}</li>
				<li v-if="result.highlightsMissed">{{ t('merlin', 'Highlights not found in the text: {count}', { count: result.highlightsMissed }) }}</li>
				<li v-if="result.withoutText">{{ t('merlin', 'Still without text (use “Retry” in the article, or import the file again): {count}', { count: result.withoutText }) }}</li>
			</ul>
		</section>

		<section v-if="exportFormats.length" class="transfer__block">
			<h3 class="transfer__title">{{ t('merlin', 'Export') }}</h3>
			<p class="transfer__hint">
				{{ t('merlin', 'Download all saved web articles with tags, favorites and archive status. Highlights and comments are not included, and only the Wallabag file contains the article text. Upload the file in the other service yourself.') }}
			</p>
			<div class="transfer__actions">
				<a
					v-for="format in exportFormats"
					:key="format.id"
					class="transfer__button"
					:href="exportUrl(format.id)"
					download>
					{{ t('merlin', 'For {name} ({type})', { name: formatName(format), type: format.extension.toUpperCase() }) }}
				</a>
			</div>
		</section>
	</div>
</template>

<script>
import {
	analyzeImport, cancelImport, exportUrl, fetchImportedContent,
	listTransferFormats, runImport, uploadImport,
} from '../api/transfer.js'

export default {
	name: 'TransferSettings',

	data() {
		return {
			formats: [],
			step: 'choose', // choose, uploading, preview, importing, fetching, done
			preview: null,
			uploadId: null,
			progress: 0,
			fetchTotal: 0,
			fetchDone: 0,
			stopped: false,
			error: '',
			result: {},
		}
	},

	computed: {
		exportFormats() {
			return this.formats.filter(f => f.export)
		},
		accept() {
			return this.formats.filter(f => f.import).map(f => '.' + f.importExtension).join(',')
		},
		importNames() {
			return this.formats.filter(f => f.import).map(f => `${this.formatName(f)} (${f.importExtension.toUpperCase()})`).join(', ')
		},
		previewRows() {
			const p = this.preview
			const format = this.formats.find(f => f.id === p.format)
			return [
				{ label: t('merlin', 'Service'), value: format ? this.formatName(format) : p.format },
				{ label: t('merlin', 'Articles'), value: p.total },
				{ label: t('merlin', 'Archived'), value: p.archived },
				{ label: t('merlin', 'Favorites'), value: p.favorites },
				{ label: t('merlin', 'Tags'), value: p.tags },
				{ label: t('merlin', 'Highlights'), value: p.highlights },
			]
		},
		busyLabel() {
			switch (this.step) {
			case 'uploading': return t('merlin', 'Reading file…')
			case 'importing': return t('merlin', 'Importing…')
			case 'fetching': return t('merlin', 'Fetching article texts: {done} of {total}', { done: this.fetchDone, total: this.fetchTotal })
			default: return ''
			}
		},
	},

	async mounted() {
		window.addEventListener('beforeunload', this.warnBeforeLeaving)
		try {
			this.formats = await listTransferFormats()
		} catch (e) {
			this.error = this.message(e)
		}
	},

	beforeUnmount() {
		this.stopped = true
		window.removeEventListener('beforeunload', this.warnBeforeLeaving)
	},

	methods: {
		exportUrl,

		formatName(format) {
			return format.experimental ? t('merlin', '{name} (experimental)', { name: format.label }) : format.label
		},

		warnBeforeLeaving(event) {
			if (this.step === 'importing' || this.step === 'fetching') {
				event.preventDefault()
				event.returnValue = ''
			}
		},

		message(error) {
			switch (error?.response?.data?.error) {
			case 'import_unknown_format': return t('merlin', 'This file is not a supported export.')
			case 'import_invalid_file': return t('merlin', 'The file is damaged or incomplete.')
			case 'import_too_large': return t('merlin', 'The file is too large (256 MB at most).')
			default: return t('merlin', 'Something went wrong. Please try again.')
			}
		},

		async chooseFile(event) {
			const file = event.target.files[0]
			event.target.value = ''
			if (!file) {
				return
			}
			this.error = ''
			this.progress = 0
			this.step = 'uploading'
			try {
				this.uploadId = await uploadImport(file, percent => { this.progress = percent })
				this.preview = await analyzeImport(this.uploadId)
				this.step = 'preview'
			} catch (e) {
				this.error = this.message(e)
				this.step = 'choose'
			}
		},

		async cancel() {
			this.step = 'choose'
			await cancelImport().catch(() => {})
		},

		async startImport() {
			const result = { imported: 0, skipped: 0, failed: 0, highlightsMissed: 0, withoutText: 0 }
			const fetch = []
			this.error = ''
			this.stopped = false
			this.progress = 0
			this.step = 'importing'
			try {
				let offset = 0
				let done = false
				while (!done && !this.stopped) {
					const batch = await runImport(this.uploadId, offset)
					for (const key of ['imported', 'skipped', 'failed', 'highlightsMissed']) {
						result[key] += batch[key]
					}
					fetch.push(...batch.fetch)
					offset = batch.nextOffset
					done = batch.done
					this.progress = Math.round((result.imported + result.skipped + result.failed) / Math.max(1, this.preview.total) * 100)
				}
			} catch (e) {
				this.error = this.message(e)
			}

			this.fetchTotal = fetch.length
			this.fetchDone = 0
			this.progress = 0
			if (fetch.length) {
				this.step = 'fetching'
			}
			for (const id of fetch) {
				if (this.stopped) {
					break
				}
				// Ein einzelner Fehlschlag hält die anderen nicht auf.
				const ok = await fetchImportedContent(id).catch(() => false)
				result.withoutText += ok ? 0 : 1
				this.fetchDone++
				this.progress = Math.round(this.fetchDone / this.fetchTotal * 100)
			}
			result.withoutText += this.fetchTotal - this.fetchDone
			this.result = result
			this.step = 'done'
			this.$store.dispatch('fetchTags')
			this.$store.dispatch('fetchCounts')
			this.$store.dispatch('fetchArticles')
		},
	},
}
</script>

<style scoped>
.transfer__block + .transfer__block {
	margin-top: 24px;
	padding-top: 20px;
	border-top: 1px solid var(--color-border);
}

.transfer__title {
	margin: 0 0 6px;
	font-size: 15px;
	font-weight: 600;
}

.transfer__hint {
	margin: 0 0 12px;
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.transfer__actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}

/* Höhere Spezifität gegen Nextclouds globale Button-Regeln. */
.transfer .transfer__button {
	display: inline-flex;
	align-items: center;
	min-height: 36px;
	margin: 0;
	padding: 0 16px;
	border: 1px solid var(--color-border);
	border-radius: 999px;
	background: var(--color-main-background);
	color: var(--color-main-text);
	font-size: 13px;
	font-weight: 600;
	text-decoration: none;
	cursor: pointer;
}

.transfer .transfer__button:hover {
	background: var(--color-background-hover);
}

.transfer .transfer__button--primary {
	border-color: transparent;
	background: var(--color-primary-element, #0082c9);
	color: var(--color-primary-element-text, #fff);
}

.transfer .transfer__button--primary:hover {
	background: var(--color-primary-element-hover, #006aa3);
}

.transfer__button:focus-within {
	outline: 2px solid var(--color-primary-element, #0082c9);
	outline-offset: 2px;
}

/* Unsichtbar, aber per Tastatur erreichbar. */
.transfer__file {
	position: absolute;
	width: 1px;
	height: 1px;
	opacity: 0;
}

.transfer__alert {
	margin: 12px 0;
	padding: 8px 12px;
	border-radius: 8px;
	border: 1px solid var(--color-error, #c02020);
	color: var(--color-error-text, #c02020);
}

.transfer__summary {
	margin: 0 0 12px;
	max-width: 320px;
}

.transfer__row {
	display: flex;
	justify-content: space-between;
	padding: 4px 0;
	border-bottom: 1px solid var(--color-border);
}

.transfer__row dd {
	margin: 0;
	font-variant-numeric: tabular-nums;
}

.transfer__progress {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px;
	margin-top: 12px;
}

.transfer__progress progress {
	flex: 1;
	min-width: 160px;
}

.transfer__result {
	margin: 12px 0 0;
	padding-left: 18px;
	list-style: disc;
}
</style>
