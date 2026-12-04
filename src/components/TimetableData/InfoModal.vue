<!-- This is the info modal that displays info about the ideal timetable format for correct and complete parsing by the backend.-->
<script setup lang="ts">
import { onMounted, onBeforeUnmount } from 'vue'

const emit = defineEmits(['close'])

/**
 * Closes the modal when the Escape key is pressed.
 * @param event - Keyboard event from the window listener.
 */
function handleKeyDown(event: KeyboardEvent): void {
	if (event.key === 'Escape') {
		emit('close')
	}
}

onMounted(() => {
	window.addEventListener('keydown', handleKeyDown)
})

onBeforeUnmount(() => {
	window.removeEventListener('keydown', handleKeyDown)
})
</script>

<template>
	<!-- clicking overlay closes the modal -->
	<div :class="$style.modalOverlay" @click.self="emit('close')">
		<!-- modal content container -->
		<div
			:class="$style.modalContent"
			role="dialog"
			aria-modal="true"
			aria-labelledby="info-modal-title">
			<h3 id="info-modal-title" style="margin-top: 0;">
				Ideal Timetable Format
			</h3>
			<p style="font-size: 14px; line-height: 1.5; margin-bottom: 12px;">
				To ensure the timetable data is extracted correctly and completely, please use the following format for the activities in your Excel file:
			</p>
			<!-- template pattern example -->
			<div :class="$style.patternBox">
				[Activity Name] ([Type]), [Staff Name], [Other details] sala/room [Location]
			</div>
			<p style="font-size: 14px; font-style: italic; margin-top: 16px;">
				Do not forget the commas between the fields!
			</p>
			<p style="font-size: 14px; font-style: italic; margin-top: 16px;">
				(Important) Make sure that activities that span over multiple hours are MERGED over the rows of the span (otherwise the extracted time of those activities will not be extracted accurately).
			</p>
			<br>
			<!-- detailed explanation of the fields -->
			<ul style="font-size: 14px; line-height: 1.5; padding-left: 20px;">
				<li><strong>Activity Name:</strong> E.g., "Baze de Date", "Introducere in Programare".</li>
				<li><strong>Type:</strong> Must be inside parentheses. E.g., <code>(c)</code>, <code>(s)</code>, <code>(l)</code>, <code>(p)</code>, <code>(curs)</code>, <code>(seminar)</code>.</li>
				<li><strong>Staff Name:</strong> The name of the teacher (titles like "prof.", "ș.l.", "ing." are filtered out automatically).</li>
				<li><strong>Location:</strong> Ideally preceded by the word "sala" or "room" (e.g., <code>sala SPM101</code>, <code>sala A101</code>).</li>
			</ul>
			<!-- examples list -->
			<p style="font-size: 14px; font-weight: bold; margin-top: 16px;">
				Examples:
			</p>
			<ul :class="$style.examplesList">
				<li>Introducere in Programare (c), Popescu Ion, sapt 1-7, sala A101</li>
				<li>Baze de Date (s), Ionescu Maria, sala SPM101</li>
				<li>Sisteme de Operare (curs), Munteanu Vasile, luni 10-12, sala P14</li>
				<li>GAC (l), Popescu Daniel, room S4</li>
			</ul>
			<!-- general guidelines and info -->
			<p style="font-size: 12px; font-style: italic; margin-top: 16px;">
				* Overlapping courses (same activity, type, and day with overlapping times) are skipped.
			</p>
			<p style="font-size: 12px; font-style: italic;">
				* Details of the activity in the timetable can be omitted (like name, type, staff name, details or location) but will be marked as "Unknown" in the table.
			</p>
			<p style="font-size: 12px; font-style: italic;">
				* The app was built using the <u><a href="https://uptro29158-my.sharepoint.com/:x:/g/personal/ana_dan_upt_ro/IQDDx-awZXBRRLYZuHigTmGPAcwxeBOV6yr2kTruw5XhFwA" target="_blank" rel="noopener noreferrer">2025-2026 CTI timetable</a></u> as a model.
			</p>
			<!-- action footer containing close button -->
			<div style="display: flex; justify-content: flex-end; margin-top: 24px;">
				<button type="button" class="button primary" @click="emit('close')">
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
	top: 0;
	bottom: 0;
	inset-inline: 0;
	background: rgba(0, 0, 0, 0.5);
	display: flex;
	justify-content: center;
	align-items: center;
	z-index: 10000;
}

/* center modal window adaptive to Light & Dark theme */
.modalContent {
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
	padding: 24px;
	border-radius: var(--border-radius-large, 8px);
	border: 1px solid var(--color-border, #dcdcdc);
	max-width: 600px;
	width: 100%;
	max-height: 90vh;
	overflow-y: auto;
	box-shadow: 0 4px 12px var(--color-box-shadow, rgba(0, 0, 0, 0.2));
}

.patternBox {
	background: var(--color-background-dark, #f5f5f5);
	color: var(--color-main-text, #222);
	padding: 12px;
	border-radius: 6px;
	border: 1px solid var(--color-border, #ccc);
	font-family: monospace;
	margin-bottom: 16px;
}

.examplesList {
	font-size: 13px;
	line-height: 1.5;
	padding-inline-start: 20px;
	color: var(--color-text-maxcontrast, #555);
}
</style>
