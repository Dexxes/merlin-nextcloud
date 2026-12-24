<template>
	<NcActions
		v-if="links.length > 1"
		type="secondary"
		:menu-name="t('merlin', 'Search on Genios')"
		:force-menu="true">
		<template #icon>
			<OpenInNew :size="18" />
		</template>
		<NcActionLink
			v-for="link in links"
			:key="link.url"
			:href="link.url"
			target="_blank"
			rel="noopener noreferrer"
			:close-after-click="true">
			<template #icon>
				<OpenInNew :size="18" />
			</template>
			{{ link.name }}
		</NcActionLink>
	</NcActions>
	<NcButton
		v-else-if="links.length"
		type="secondary"
		:href="links[0].url"
		target="_blank"
		rel="noopener noreferrer">
		<template #icon>
			<OpenInNew :size="18" />
		</template>
		{{ t('merlin', 'Search on Genios') }}
	</NcButton>
</template>

<script>
import { NcActionLink, NcActions, NcButton } from '@nextcloud/vue'
import OpenInNew from 'vue-material-design-icons/OpenInNew.vue'

/** „Bei Genios suchen“: ein Button, bei mehreren Bibliotheken ein Menü zur Auswahl. */
export default {
	name: 'GeniosButton',

	components: { NcActionLink, NcActions, NcButton, OpenInNew },

	props: {
		/** @type {Array<{name: string, url: string}>} */
		links: { type: Array, required: true },
	},
}
</script>

<style>
/* Das Menü hängt außerhalb der Komponente; im Standalone fehlt der Listen-Reset. */
.v-popper__popper li.action {
	list-style: none;
}
</style>
