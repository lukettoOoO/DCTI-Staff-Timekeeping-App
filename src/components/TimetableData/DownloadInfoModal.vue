<!-- This is the download info modal that displays info about how to download the timetable from UPT sharepoint-->
<script setup lang="ts">
import { imagePath } from '@nextcloud/router'

defineEmits(['close'])

const downloadInfoImagePath = imagePath('dctistafftimekeepingapp', 'timetable_download_info.jpeg') // path to the image that shows the steps to download the timetable from UPT sharepoint
</script>

<template>
	<!-- clicking overlay closes the modal -->
	<div :class="$style.modalOverlay" @click.self="$emit('close')">
		<!-- modal content container -->
		<div :class="$style.modalContent">
			<h3 style="margin-top: 0;">
				How to Download the Timetable
			</h3>
			<p>To download the timetable from UPT Sharepoint, follow these steps:</p>
			<div style="margin-left: 5%;">
				<ol>
					<li>Go to the <a href="https://ac.upt.ro/orare/" target="_blank" rel="noopener noreferrer">UPT AC official website at the timetables (Orare) section</a></li>
					<li>Click on the link for the <strong>CTI department</strong> to access the timetable.</li>
					<li>In the Excel sharepoint, go to File/Fișier ➔ Create a copy/Creați o copie ➔ Download a copy/Descărcați o copie</li>
					<li>The downloaded file will be in Excel (.xlsx) format.</li>
					<li>Upload the downloaded Excel file using the upload form in this application.</li>
				</ol>
			</div>
			<img :src="downloadInfoImagePath" alt="Timetable Download Steps" style="max-width: 100%; height: auto; margin-top: 16px;">
			<!-- action footer containing close button -->
			<div style="display: flex; justify-content: flex-end; margin-top: 24px;">
				<button type="button" class="button primary" @click="$emit('close')">
					Close
				</button>
			</div>
		</div>
	</div>
</template>

<style module>
/* semi-transparent dark background overlay */
.modalOverlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 10000;
}

/* center white modal window with scroll fallback */
.modalContent {
    background: var(--color-main-background, #fff);
    padding: 24px;
    border-radius: var(--border-radius-large, 8px);
    max-width: 600px;
    width: 100%;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}
</style>
