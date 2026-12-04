<!--
This is the DocumentDownloadCards component. It is used to display the download cards for the document download page.
-->
<script setup lang="ts">
import FileDocumentOutlineIcon from 'vue-material-design-icons/FileDocumentOutline.vue' // SVG icon for the weekly Annex card
import FileTableOutlineIcon from 'vue-material-design-icons/FileTableOutline.vue' // SVG icon for the Monthly Timesheet card

defineProps<{
	isDownloadingAnnex?: boolean // indicates when the Annex workbook is being generated
	isDownloadingMonthly?: boolean // indicates when the Monthly Timesheet workbook is being generated
}>()

// emits the 'downloadAnnex' and 'downloadMonthlyTimesheet' events to the parent component
const emit = defineEmits(['downloadAnnex', 'downloadMonthlyTimesheet'])
</script>

<template>
	<!-- container for the cards -->
	<div :class="$style.cardsWrapper">
		<!-- download card for the annex -->
		<div :class="$style.docCard">
			<div :class="$style.docIcon">
				<FileDocumentOutlineIcon :size="36" />
			</div>
			<h3>Timesheet Annex</h3>
			<p>Generates the weekly annex workbook (TCMDD-săpt-N) with a breakdown of activities by time intervals and days.</p>
			<button
				type="button"
				class="button primary"
				:disabled="isDownloadingAnnex"
				@click="emit('downloadAnnex')">
				{{ isDownloadingAnnex ? 'Generating Excel...' : 'Download Excel' }}
			</button>
		</div>
		<!-- download card for the monthly timesheet -->
		<div :class="$style.docCard">
			<div :class="$style.docIcon">
				<FileTableOutlineIcon :size="36" />
			</div>
			<h3>Monthly Timesheet</h3>
			<p>Generates the monthly timesheet (Pontaj) aggregating weekly category hours alongside the Luna and Zile_libere+CO sheets.</p>
			<button
				type="button"
				class="button primary"
				:disabled="isDownloadingMonthly"
				@click="emit('downloadMonthlyTimesheet')">
				{{ isDownloadingMonthly ? 'Generating Excel...' : 'Download Excel' }}
			</button>
		</div>
	</div>
</template>

<style module>
/* styles for the download cards of the document download page */
.cardsWrapper {
	display: flex;
	gap: 24px;
	flex-wrap: wrap;
	margin-bottom: 24px;
}

/* styles for the download card (theme-adaptive Light & Dark) */
.docCard {
	background-color: var(--color-background-dark, #f5f5f5);
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	padding: 24px;
	flex: 1;
	min-width: 300px;
	max-width: 400px;
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 12px;
	box-shadow: 0 2px 4px var(--color-box-shadow, rgba(0, 0, 0, 0.06));
}

/* styles for the SVG icon wrapper */
.docIcon {
	display: flex;
	align-items: center;
	justify-content: center;
	width: 44px;
	height: 44px;
	color: var(--color-primary-element, #0082c9);
	margin-bottom: 4px;
}

/* styles for the header of the card */
.docCard h3 {
	margin: 0;
	font-size: 18px;
	color: var(--color-main-text, #222);
}

/* styles for the paragraph */
.docCard p {
	color: var(--color-text-maxcontrast, #555);
	font-size: 14px;
	line-height: 1.4;
	flex-grow: 1;
}
</style>
