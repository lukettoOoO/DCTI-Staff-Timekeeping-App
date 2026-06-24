<!-- This is the first panel that the user uses for uploading the Excel file and extracting the activities from it which are passed down to the database and calendar view.-->
<script setup lang="ts">
	import { ref } from 'vue'
	import type { Course } from '../utils/activityUtils'
	import { isMyCourse } from '../utils/activityUtils'
	import { showToast } from '../utils/toastUtils'
	import FileUploadSection from '../components/TimetableData/FileUploadSection.vue' // the section responsible for the upload form
	import ExtractedCoursesTable from '../components/TimetableData/ExtractedCoursesTable.vue' // the interactive table where the user can edit/delete/claim extracted activities from the timetable
	import InfoModal from '../components/TimetableData/InfoModal.vue' // the modal that displays general information about the ideal structure of the Excel file 

	const coursesList = ref<Course[]>([]) // holds the array of extracted activities from the uploaded Excel timetable (initially empty)
	const currentUser = ref<string>('') // holds the username of the currently logged-in Nextcloud user
	const showInfoModal = ref(false) // controls the visibility of the InfoModal (true = visible, false = hidden)

	const emit = defineEmits(['goToView', 'fileUploaded']) // function that emits events to parent components

	/**
	 * Emits the "goToView" event with the list of extracted activities and the current logged-in user to the parent component. 
	 * This event is used to navigate to the next step of the application (Timetable View).
	 * This function is triggered when the user clicks the "Next" button in the TimetableData view. 
	 * It passes the list of extracted activities and the current logged-in user to the parent component, which then navigates to the Timetable View.
	 */
	function navigateToNextStep() {
		emit('goToView', { courses: coursesList.value, user: currentUser.value }) // pass the courses data and current logged in user to parent component, App.vue, as a payload
	}

	/**
	 * Handles the upload of a new file and updates the list of extracted activities and the current logged-in user. 
	 * This function is triggered when the user clicks the "Upload" button in the FileUploadSection component. 
	 * It updates the list of extracted activities and the current logged-in user, and then emits the "fileUploaded" event to the parent component. 
	 * It also automatically saves the user's own courses to the database. 
	 * @param data - the object containing the extracted courses from the uploaded Excel file and the current logged-in user's name
	 */
	function handleUploadComplete(data: { courses: Course[], user: string }) {
		currentUser.value = data.user
		coursesList.value = data.courses

        const myCoursesToSave: Course[] = []

		// iterate through the extracted activities and check if the current user is the staff member for the activity
        coursesList.value.forEach((c) => {
			// if the current user is the staff member for the activity, check for time overlaps with already saved courses of the current user
            if (isMyCourse(c.staff, currentUser.value)) {
                const startHour = parseInt(c.start_time.split(':')[0] ?? '0', 10)
                const endHour = parseInt(c.end_time.split(':')[0] ?? '0', 10)
                
                const isOverlapping = myCoursesToSave.some(savedCourse => {
                    if (savedCourse.day !== c.day) 
						return false // if the day is different, it's not overlapping
                    const sStart = parseInt(savedCourse.start_time.split(':')[0] ?? '0', 10)
                    const sEnd = parseInt(savedCourse.end_time.split(':')[0] ?? '0', 10)
                    return (startHour < sEnd && endHour > sStart) // check for time overlap
                })

				// add the course to the list of courses to save if there's no overlap
                if (!isOverlapping) {
                    myCoursesToSave.push(c)
                } else {
                    console.warn(`Skipped auto-save due to overlapping: ${c.activity}`)
                }
            }
        })

		// show toast notification with the number of auto-saved courses
		if (myCoursesToSave.length > 0) {
			showToast(`${myCoursesToSave.length} course(s) automatically assigned to you.`)
		}

		// emit the 'fileUploaded' event to the parent component `App.vue` to hide the sidebar
		emit('fileUploaded')
	}
</script>

<template>
	<!-- main container for the timetable data view -->
	<div :class="$style.formContainer">
		<!-- file upload section that handles the file selection and upload progress -->
		<FileUploadSection 
			@showInfo="showInfoModal = true" 
			@uploadComplete="handleUploadComplete" 
		/>

		<!-- navigate to next step button -->
		<div v-if="coursesList.length > 0" style="display: flex; justify-content: flex-end; margin-top: 16px;">
			<button type="button" @click="navigateToNextStep" class="button primary">Next: Timetable View &rarr;</button>
		</div>

		<!-- table showing the extracted activities where the user can review them -->
		<ExtractedCoursesTable 
			v-if="coursesList.length > 0" 
			v-model:coursesList="coursesList"
			:currentUser="currentUser" 
		/>

		<!-- modal that shows help information about the spreadsheet structure -->
		<InfoModal v-if="showInfoModal" @close="showInfoModal = false" />
	</div>
</template>

<style module>
/* layout container for the upload form and table view */
.formContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}
</style>
