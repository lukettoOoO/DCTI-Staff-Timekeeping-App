<script setup lang="ts">
	import { ref, computed } from 'vue'
	import axios from '@nextcloud/axios'
	import { generateUrl } from '@nextcloud/router'
	import type { Course } from '../utils/activityUtils'
	import { isMyCourse } from '../utils/activityUtils'
	import FileUploadSection from '../components/TimetableData/FileUploadSection.vue'
	import ExtractedCoursesTable from '../components/TimetableData/ExtractedCoursesTable.vue'
	import InfoModal from '../components/TimetableData/InfoModal.vue'

	const coursesList = ref<Course[]>([])
	const currentUser = ref<string>('')

	const emit = defineEmits(['goToView', 'fileUploaded']) 

	const showInfoModal = ref(false)



	// simple toast function to show temporary messages to the user, for ex. after claiming a course or if there's an error
	function showToast(message: string) {
		const toast = document.createElement("div");
		toast.textContent = message;

		toast.style.position = "fixed";
		toast.style.bottom = "20px";
		toast.style.right = "20px";
		toast.style.background = "#333";
		toast.style.color = "white";
		toast.style.padding = "12px 18px";
		toast.style.borderRadius = "10px";
		toast.style.boxShadow = "0 4px 12px rgba(0,0,0,0.2)";
		toast.style.zIndex = "9999";
		toast.style.fontSize = "14px";
		toast.style.opacity = "0";
		toast.style.transition = "opacity 0.3s ease";

		document.body.appendChild(toast);

		setTimeout(() => {
			toast.style.opacity = "1";
		}, 10);

		setTimeout(() => {
			toast.style.opacity = "0";
			setTimeout(() => {
			toast.remove();
			}, 300);
		}, 3000);
	}

	function navigateToNextStep() {
		emit('goToView', { courses: coursesList.value, user: currentUser.value }) // pass the courses data and current logged in user to the next component
	}


	function handleUploadComplete(data: { courses: Course[], user: string }) {
		currentUser.value = data.user
		coursesList.value = data.courses

		const myCoursesIndices: number[] = []
        const myCoursesToSave: Course[] = []

        coursesList.value.forEach((c, idx) => {
            if (isMyCourse(c.staff, currentUser.value)) {
                const startHour = parseInt(c.start_time.split(':')[0] ?? '0', 10)
                const endHour = parseInt(c.end_time.split(':')[0] ?? '0', 10)
                
                const isOverlapping = myCoursesToSave.some(savedCourse => {
                    if (savedCourse.day !== c.day) return false
                    const sStart = parseInt(savedCourse.start_time.split(':')[0] ?? '0', 10)
                    const sEnd = parseInt(savedCourse.end_time.split(':')[0] ?? '0', 10)
                    return (startHour < sEnd && endHour > sStart)
                })

                if (!isOverlapping) {
                    myCoursesIndices.push(idx)
                    myCoursesToSave.push(c)
                } else {
                    console.warn(`Skipped auto-save due to overlapping: ${c.activity}`)
                }
            }
        })

		if (myCoursesToSave.length > 0) {
			showToast(`${myCoursesToSave.length} course(s) automatically assigned to you.`)
		}

		emit('fileUploaded')
	}

</script>

<template>
	<div :class="$style.formContainer">
		<FileUploadSection 
			@showInfo="showInfoModal = true" 
			@uploadComplete="handleUploadComplete" 
		/>

		<!-- navigate to next step button -->
		<div v-if="coursesList.length > 0" style="display: flex; justify-content: flex-end; margin-top: 16px;">
			<button type="button" @click="navigateToNextStep" class="button primary">Next: Timetable View &rarr;</button>
		</div>

		<ExtractedCoursesTable 
			v-if="coursesList.length > 0" 
			v-model:coursesList="coursesList"
			:currentUser="currentUser" 
		/>

		<InfoModal v-if="showInfoModal" @close="showInfoModal = false" />
	</div>
</template>

<style module>
.formContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}
</style>
