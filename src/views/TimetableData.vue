<!-- This is the first panel that the user uses for uploading the Excel file and extracting the activities from it which are passed down to the database and calendar view.-->
<script setup lang="ts">
import { ref, computed } from 'vue'
import type { Course } from '../utils/activityUtils'
import { isMyCourse, sanitizeDisplayName } from '../utils/activityUtils'
import { showInfoToast, showSuccessToast } from '../utils/toastUtils'
import FileUploadSection from '../components/TimetableData/FileUploadSection.vue' // the section responsible for the upload form
import ExtractedCoursesTable from '../components/TimetableData/ExtractedCoursesTable.vue' // the interactive table where the user can edit/delete/claim extracted activities from the timetable
import InfoModal from '../components/TimetableData/InfoModal.vue' // the modal that displays general information about the ideal structure of the Excel file
import DownloadInfoModal from '../components/TimetableData/DownloadInfoModal.vue' // the modal that displays information about how to download the timetable from UPT Sharepoint

// props passed from App.vue so extracted courses survive sidebar tab navigation
const props = withDefaults(defineProps<{
	courses?: Course[]
	currentUser?: string
}>(), {
	courses: () => [],
	currentUser: '',
})

const emit = defineEmits(['update:courses', 'goToView', 'fileUploaded']) // functions that emit events to parent components

// two-way computed wrapper keeping extracted courses synchronized with App.vue
const coursesList = computed<Course[]>({
	get: () => props.courses,
	set: (val) => emit('update:courses', val),
})

const uploadedUser = ref<string>('') // holds the sanitized display name returned from the upload endpoint
const showInfoModal = ref(false) // controls the visibility of the InfoModal (true = visible, false = hidden)
const showDownloadInfoModal = ref(false) // controls the visibility of the DownloadInfoModal (true = visible, false = hidden)

// resolve the active display name without ever falling back to an AD UUID
const effectiveUser = computed(() => {
	return sanitizeDisplayName(uploadedUser.value) || sanitizeDisplayName(props.currentUser)
})

// count how many courses are currently marked as claimed for import
const claimedCount = computed(() => {
	return coursesList.value.filter(course => course.claimed === true).length
})

/**
 * Emits the "goToView" event with the list of extracted activities and the current logged-in user to the parent component.
 * This event is used to navigate to the next step of the application (Timetable View).
 * This function is triggered when the user clicks the "Next" button in the TimetableData view.
 */
function navigateToNextStep(): void {
	emit('goToView', { courses: coursesList.value, user: effectiveUser.value }) // pass the courses data and current logged-in user to parent component, App.vue, as a payload
}

/**
 * Handles the upload of a new file and updates the list of extracted activities and the current logged-in user.
 * This function is triggered when the FileUploadSection component emits uploadComplete.
 * It marks matching non-overlapping courses with `claimed: true`, preserves `original_staff`, and shows a toast summary.
 * @param data - The object containing the extracted courses from the uploaded Excel file and the current logged-in user's name.
 * @param data.courses - Array of parsed and normalized course objects.
 * @param data.user - Sanitized display name returned by the upload endpoint.
 */
function handleUploadComplete(data: { courses: Course[], user: string }): void {
	const sanitized = sanitizeDisplayName(data.user)
	if (sanitized !== '') {
		uploadedUser.value = sanitized
	}

	const userToMatch = effectiveUser.value
	const claimedSlots: Course[] = []
	let skippedOverlapCount = 0

	// iterate through the extracted activities and check if the current user is the staff member for each activity
	const mapped = data.courses.map((rawCourse) => {
		const baseCourse: Course = {
			...rawCourse,
			original_staff: rawCourse.original_staff ?? rawCourse.staff,
			claimed: false,
		}

		// if the current user is the staff member for the activity, check for time overlaps with already claimed courses
		if (userToMatch !== '' && isMyCourse(baseCourse.staff, userToMatch)) {
			const startHour = parseInt(baseCourse.start_time.split(':')[0] ?? '0', 10)
			const endHour = parseInt(baseCourse.end_time.split(':')[0] ?? '0', 10)

			const isOverlapping = claimedSlots.some((savedCourse) => {
				if (savedCourse.day !== baseCourse.day) { return false } // if the day is different, it's not overlapping
				const sStart = parseInt(savedCourse.start_time.split(':')[0] ?? '0', 10)
				const sEnd = parseInt(savedCourse.end_time.split(':')[0] ?? '0', 10)
				return startHour < sEnd && endHour > sStart // check for time overlap
			})

			// mark the course as claimed if there's no overlap
			if (!isOverlapping) {
				baseCourse.claimed = true
				claimedSlots.push(baseCourse)
			} else {
				skippedOverlapCount++
			}
		}

		return baseCourse
	})

	coursesList.value = mapped

	// show toast notification with the number of auto-claimed courses
	if (claimedSlots.length > 0) {
		showSuccessToast(`${claimedSlots.length} course(s) automatically assigned to you.`)
	} else {
		showInfoToast(`Extracted ${mapped.length} course(s). Use Claim on the courses belonging to you.`)
	}

	if (skippedOverlapCount > 0) {
		showInfoToast(`${skippedOverlapCount} matching overlapping course(s) were left unclaimed for manual review.`)
	}

	// emit the 'fileUploaded' event to the parent component `App.vue` to sync displayName and hide the sidebar
	emit('fileUploaded', effectiveUser.value)
}
</script>

<template>
	<!-- main container for the timetable data view -->
	<div :class="$style.formContainer">
		<!-- file upload section that handles the file selection and upload progress -->
		<FileUploadSection
			@show-info="showInfoModal = true"
			@show-download-info="showDownloadInfoModal = true"
			@upload-complete="handleUploadComplete" />

		<!-- summary badge and navigate to next step button -->
		<div v-if="coursesList.length > 0" :class="$style.nextActionBar">
			<span :class="$style.selectionSummary">
				<strong>{{ claimedCount }}</strong> of {{ coursesList.length }} extracted course(s) selected for import
			</span>
			<button type="button" class="button primary" @click="navigateToNextStep">
				Next: Timetable View &rarr;
			</button>
		</div>

		<!-- table showing the extracted activities where the user can review, filter, claim/unclaim, or edit them -->
		<ExtractedCoursesTable
			v-if="coursesList.length > 0"
			v-model:courses-list="coursesList"
			:current-user="effectiveUser" />

		<!-- modal that shows help information about the spreadsheet structure -->
		<InfoModal v-if="showInfoModal" @close="showInfoModal = false" />
		<!-- modal that shows help information about downloading the timetable from UPT Sharepoint -->
		<DownloadInfoModal v-if="showDownloadInfoModal" @close="showDownloadInfoModal = false" />
	</div>
</template>

<style module>
/* layout container for the upload form and table view */
.formContainer {
	padding: 24px;
	max-width: 1400px;
	margin: 0 auto;
}

/* flex bar holding selection counter badge and next step button */
.nextActionBar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: flex-end;
	gap: 12px;
	margin-top: 16px;
}

/* pill badge summarizing how many courses are claimed for import */
.selectionSummary {
	font-size: 13px;
	color: var(--color-text-maxcontrast, #555);
	background-color: var(--color-background-dark, #f5f5f5);
	border: 1px solid var(--color-border, #dcdcdc);
	border-radius: var(--border-radius-pill, 16px);
	padding: 6px 12px;
}
</style>
