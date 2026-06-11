<script setup lang="ts">
	import { ref, computed } from 'vue'
	import axios from '@nextcloud/axios'
	import { generateUrl } from '@nextcloud/router'
	import type { Course } from '../utils/courseUtils'
	import { isMyCourse } from '../utils/courseUtils'
	import FileUploadSection from '../components/FileUploadSection.vue'
	import ExtractedCoursesTable from '../components/ExtractedCoursesTable.vue'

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

		<!-- Info Modal -->
		<div v-if="showInfoModal" :class="$style.modalOverlay">
			<div :class="$style.modalContent">
				<h3 style="margin-top: 0;">Ideal Timetable Format</h3>
				<p style="font-size: 14px; line-height: 1.5; margin-bottom: 12px;">
					To ensure the timetable data is extracted correctly and completely, please use the following format for the activities in your Excel file:
				</p>
				<div style="background: var(--color-background-dark, #27272e); padding: 12px; border-radius: 6px; border: 1px solid var(--color-border, #444); font-family: monospace; margin-bottom: 16px;">
					[Activity Name] ([Type]), [Staff Name], [Other details] sala/room [Location]
				</div>
				<p style="font-size: 14px; font-style: italic; margin-top: 16px;">Do not forget the commas between the fields!</p>
				<br>
				<ul style="font-size: 14px; line-height: 1.5; padding-left: 20px;">
					<li><strong>Activity Name:</strong> E.g., "Baze de Date", "Introducere in Programare".</li>
					<li><strong>Type:</strong> Must be inside parentheses. E.g., <code>(c)</code>, <code>(s)</code>, <code>(l)</code>, <code>(p)</code>, <code>(curs)</code>, <code>(seminar)</code>.</li>
					<li><strong>Staff Name:</strong> The name of the teacher (titles like "prof.", "ș.l." are filtered out automatically).</li>
					<li><strong>Location:</strong> Ideally preceded by the word "sala" or "room" (e.g., <code>sala SPM101</code>, <code>sala A101</code>).</li>
				</ul>
				<p style="font-size: 14px; font-weight: bold; margin-top: 16px;">Examples:</p>
				<ul style="font-size: 13px; line-height: 1.5; padding-left: 20px; color: #aaa;">
					<li>Introducere in Programare (c), Popescu Ion, sapt 1-7, sala A101</li>
					<li>Baze de Date (s), Ionescu Maria, sala SPM101</li>
					<li>Sisteme de Operare (curs), Munteanu Vasile, luni 10-12, sala P14</li>
					<li>GAC (l), Popescu Daniel, room S4</li>
				</ul>
				<p style="font-size: 12px; font-style: italic; margin-top: 16px;">* Overlapping courses (same activity, type, and day with overlapping times) are skipped.</p>
				<p style="font-size: 12px; font-style: italic;">* Details of the activity in the timetable can be omitted (like name, type, staff name, details or location) but will be marked as "Unknown" in the table.</p>
				<div style="display: flex; justify-content: flex-end; margin-top: 24px;">
					<button type="button" class="button primary" @click="showInfoModal = false">Close</button>
				</div>
			</div>
		</div>
	</div>
</template>

<style module>
.formContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.modalOverlay {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 10000;
}

.modalContent {
    background: var(--color-main-background, #fff);
    padding: 24px;
    border-radius: var(--border-radius-large, 8px);
    max-width: 600px;
    width: 100%;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
}
</style>
