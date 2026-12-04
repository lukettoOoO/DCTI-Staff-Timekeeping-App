<!--
	This is the main upload form for the timetable.
	It is a sub-component of `TimetableData.vue`, and as its name suggests,
	it is responsible for handling the upload of the Excel timetable file,
	sending it to the backend, processing the response and normalizing the data
	before passing it down to the rest of the app.
-->
<script setup lang="ts">
import { ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { calculateDuration, sanitizeDisplayName } from '../../utils/activityUtils'

const emit = defineEmits(['uploadComplete', 'showInfo', 'showDownloadInfo']) // function that emits events to parent components

const fileInput = ref<HTMLInputElement | null>(null) // reactive ref that holds the HTML input element that handles file uploads
const uploadStatus = ref('') // reactive ref that holds the upload status which renders the text shown in the UI like "Uploading...", "File uploaded successfully!" or error messages
const uploadError = ref(false) // tracks whether uploadStatus represents an error state for Light/Dark theme styling

/**
 * Type guard function that checks if the given error object has a response with error data.
 * This function is used to safely access the error message from the response.
 * @param error - The error object to check.
 * @return True if the error object has a response with error data, false otherwise.
 *
 * Example:
 * ```typescript
 * if (hasResponseData(error)) {
 *     console.error(error.response.data.error)
 * }
 * ```
 */
function hasResponseData(error: unknown): error is { response: { data: { error: string } } } {
	if (typeof error === 'object' && error !== null) {
		const err = error as Record<string, unknown>
		if ('response' in err && typeof err.response === 'object' && err.response !== null) {
			const resp = err.response as Record<string, unknown>
			if ('data' in resp && typeof resp.data === 'object' && resp.data !== null) {
				const data = resp.data as Record<string, unknown>
				return 'error' in data && typeof data.error === 'string'
			}
		}
	}
	return false
}

/**
 * This function handles the submission of the file.
 * If the file input is empty, it sets the upload status to "Please select a file first.".
 * Otherwise, it creates a new FormData object, appends the file to it, and sends it to the backend using axios.
 * It updates the upload status based on the response from the backend.
 * If the upload is successful, it normalizes the data and emits the uploadComplete event.
 * If the upload fails, it sets the upload status to the error message from the backend.
 */
async function submitForm(): Promise<void> {
	// check if a file has been uploaded into the HTML form
	if (!fileInput.value?.files || fileInput.value.files.length === 0) {
		uploadError.value = true
		uploadStatus.value = 'Please select a file first.'
		return
	}

	const file = fileInput.value.files[0]
	const formData = new FormData()
	formData.append('file', file!)

	// send the POST request to the backend
	try {
		uploadError.value = false
		uploadStatus.value = 'Uploading... (this may take a few moments)'
		const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
			headers: {
				'Content-Type': 'multipart/form-data',
			},
		})

		// receive the response and sanitize user name against AD UUIDs
		const rawData = response.data?.data || response.data || {}
		const extractedData = rawData.courses || []
		const user = sanitizeDisplayName(response.data?.user)

		// parse and normalize the response to be in a standard format
		// eslint-disable-next-line @typescript-eslint/no-explicit-any
		const mappedCourses = extractedData.map((course: any) => {
			let start = '08:00'
			let end = '10:00'
			if (course.time && course.time.includes('-')) {
				const parts = course.time.split('-')
				start = parts[0].trim()
				end = parts[1].trim()
			}

			if (!start.includes(':')) {
				start = start.padStart(2, '0') + ':00'
			}
			if (!end.includes(':')) {
				end = end.padStart(2, '0') + ':00'
			}

			const lowerType = (course.type || '').toLowerCase().trim()
			let mappedType = 'Curs'

			if (lowerType === 'c' || lowerType.includes('curs')) {
				mappedType = 'Curs'
			} else if (lowerType === 's' || lowerType.includes('seminar') || lowerType.includes('sem')) {
				mappedType = 'Seminar'
			} else if (lowerType === 'l' || lowerType.includes('laborator') || lowerType.includes('lab')) {
				mappedType = 'Laborator'
			} else if (lowerType === 'p' || lowerType.includes('proiect') || lowerType.includes('pr')) {
				mappedType = 'Proiect'
			}

			return {
				...course,
				type: mappedType,
				start_time: start,
				end_time: end,
				duration_hours: calculateDuration(start, end),
			}
		})

		// update the status and emit the event to the parent TimetableData component which updates the extracted courses variable and handles the event
		uploadError.value = false
		uploadStatus.value = 'File uploaded successfully!'
		emit('uploadComplete', { courses: mappedCourses, user })
	} catch (error: unknown) {
		uploadError.value = true
		if (hasResponseData(error)) {
			// set the upload status to the error message from the backend
			uploadStatus.value = error.response.data.error
			console.error('Server Error Message:', error.response.data.error)
		} else {
			// set the upload status to a generic error message
			uploadStatus.value = 'Error occurred while uploading (check if file uses the correct format).'
			console.error('Upload Error:', error)
		}
	}
}
</script>

<template>
	<!-- main container for the upload form -->
	<div :class="$style.formContainer">
		<br>
		<h2 :class="$style.heading">
			Upload a timetable .xlsx file
		</h2>

		<div :class="$style.infoButtonsRow">
			<!-- button to trigger the info modal containing format details -->
			<button
				type="button"
				class="button"
				title="Timetable Format Info"
				:class="$style.infoButton"
				@click="$emit('showInfo')">
				See ideal timetable format
			</button>

			<!-- button to trigger the info modal containing details on how to download the timetable -->
			<button
				type="button"
				class="button"
				title="Timetable Download Info"
				:class="$style.infoButton"
				@click="$emit('showDownloadInfo')">
				See how to download the timetable
			</button>
		</div>

		<p>Please select an Excel file to extract the timetable data.</p>

		<!-- upload form that submits the file to the backend and prevents browser reload -->
		<form
			method="post"
			enctype="multipart/form-data"
			:class="$style.form"
			@submit.prevent="submitForm">
			<div :class="$style.inputGroup">
				<label for="file"><strong>File:</strong></label>
				<!-- file input limited to .xlsx files -->
				<input
					id="file"
					ref="fileInput"
					name="file"
					type="file"
					accept=".xlsx">
			</div>
			<button type="submit" class="button primary">
				Upload
			</button>
		</form>

		<!-- status indicator panel visible only when uploadStatus has a value -->
		<div v-if="uploadStatus" :class="[$style.status, uploadError ? $style.statusError : '']">
			<p>{{ uploadStatus }}</p>
		</div>
	</div>
</template>

<style module>
/* container spacing from subsequent elements */
.formContainer {
	margin-bottom: 24px;
}

.heading {
	margin: 0 0 12px 0;
}

/* horizontal wrapping container for the help modal trigger buttons */
.infoButtonsRow {
	display: flex;
	flex-wrap: wrap;
	gap: 12px;
	margin-bottom: 12px;
}

.infoButton {
	padding: 4px 10px;
	font-weight: bold;
	font-size: 14px;
}

/* vertical layout structure for form components */
.form {
	display: flex;
	flex-direction: column;
	gap: 16px;
	max-width: 400px;
}

/* container for label and input alignment */
.inputGroup {
	display: flex;
	flex-direction: column;
	gap: 8px;
}

/* style overrides for file input using nextcloud theme variables for theme compatibility */
.inputGroup input {
	padding: 8px;
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background, #fff);
	color: var(--color-main-text, #333);
}

/* distinct status message panel styling using Nextcloud theme variables for Light & Dark mode */
.status {
	margin-top: 16px;
	padding: 12px;
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-background-dark, #f5f5f5);
	color: var(--color-main-text, #222);
	border: 1px solid var(--color-border, #dcdcdc);
}

.status p {
	margin: 0;
}

/* highlight border, subtle alert tint, and bright readable error text in Light & Dark mode */
.statusError {
	background-color: color-mix(in srgb, #ff4d4f 14%, var(--color-main-background, #ffffff));
	border-color: #ef4444;
	border-color: color-mix(in srgb, #ff4d4f 75%, var(--color-main-text, #ffffff));
	color: #ff7b7b;
	color: color-mix(in srgb, #ff4d4f 68%, var(--color-main-text, #ffffff));
	font-weight: 600;
}
</style>
