<script setup lang="ts">
	import NcAppContent from '@nextcloud/vue/components/NcAppContent'
	import NcContent from '@nextcloud/vue/components/NcContent'
	import { ref, computed } from 'vue'
	import axios from '@nextcloud/axios'
	import { generateOcsUrl, generateUrl } from '@nextcloud/router'

	interface Course {
		activity: string
		staff: string
		location: string
		type: string
		day: string
		start_time: string
		end_time: string
		duration_hours: number
	}

	const availableTypes = ['Curs', 'Seminar', 'Laborator', 'Proiect']
	const availableDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
	const availableHours = [
		'08:00', '09:00', '10:00', '11:00', '12:00', '13:00', 
    	'14:00', '15:00', '16:00', '17:00', '18:00', '19:00', '20:00', '21:00', '22:00'
	]

	const fileInput = ref<HTMLInputElement | null>(null)
	const uploadStatus = ref('')

	// course list extracted from the uploaded Excel file
	const coursesList = ref<Course[]>([])
	const editingIndex = ref<number | null>(null)
	const editForm = ref<Partial<Course>>({})
	const newCourse = ref<Partial<Course>>({ 
		activity: '', 
		staff: '', 
		location: '', 
		type: 'Curs',
		day: 'Monday', 
		start_time: '08:00',
		end_time: '10:00',
		duration_hours: 2 })
	const currentUser = ref<string>('')
	const showOnlyMyCourses = ref<boolean>(false)

	const searchQuery = ref<string>('')

	const emit = defineEmits(['goToView']) // emit an event to navigate to the next step (TimetableView)

	function navigateToNextStep() {
		emit('goToView', { courses: coursesList.value, user: currentUser.value }) // pass the courses data and current logged in user to the next component
	}

	function calculateDuration(start?: string, end?: string): number {
		if(!start || !end) return 0
		const startHour = parseInt(start.split(':')[0] ?? '0', 10)
		const endHour = parseInt(end.split(':')[0] ?? '0', 10)
		return Math.max(0, endHour - startHour)
	}

	function updateEditDuration() {
		editForm.value.duration_hours = calculateDuration(editForm.value.start_time, editForm.value.end_time)
	}

	function updateNewCourseDuration() {
		newCourse.value.duration_hours = calculateDuration(newCourse.value.start_time, newCourse.value.end_time)
	}

	function getOriginalIndex(fileredIndex: number): number {
		const targetCourse = filteredCoursesList.value[fileredIndex]
		return coursesList.value.findIndex(course => course === targetCourse)
	}
		
	// delete course from the list
	function deleteCourse(index: number) {
		const realIndex = getOriginalIndex(index)
		if(realIndex !== -1) {
			coursesList.value.splice(realIndex, 1)
		}
	}

	function startEdit(index: number) {
		const realIndex = getOriginalIndex(index)
		if(realIndex !== -1) {
			editingIndex.value = realIndex
			// clone the course data to avoid direct mutation while editing
			editForm.value = { ...coursesList.value[realIndex] }
		}
	}
	
	// save edit
	function saveEdit() {
		if(editingIndex.value !== null) {
			// merge the edited form data back into the original item
			coursesList.value[editingIndex.value] = { ...coursesList.value[editingIndex.value], ...editForm.value } as Course
			// reset edit state
			editingIndex.value = null
			editForm.value = {}
		}
	}

	// cancel edit
	function cancelEdit() {
		editingIndex.value = null
		editForm.value = {}
	}

	// add new course to the list
	function addCourse() {
		if (newCourse.value.activity && newCourse.value.staff) {
			coursesList.value.push(newCourse.value as Course)
			newCourse.value = { activity: '', staff: '', location: '', type: 'Curs', day: 'Monday', start_time: '08:00', end_time: '10:00', duration_hours: 2 }
		}
	}

	function normalizeText(text: string) {
		// remove accents and convert to lowercase for better name matching
		return text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase()
	}

	function isMyCourse(staffName: string, fullName: string): boolean {
		if(!staffName || !fullName) return false

		let cleanStaff = staffName.toLowerCase().trim()
		const titles = ['prof', 'conf', 'acad', 'drd', 's.l', 's.i', 'ș.l', 'ș.i', 'c.d', 's l', 's i', 'ș l', 'ș i', 'sl', 'si', 'as', 'dr', 'cd']
		
		let changed = true
		while(changed) {
			changed = false
			for (const t of titles) {
				if (cleanStaff.startsWith(t)) {
					const nextChar = cleanStaff[t.length]
					if (!nextChar || nextChar === ' ' || nextChar === '.') {
						cleanStaff = cleanStaff.substring(t.length).trim()
						while (cleanStaff.startsWith('.')) {
							cleanStaff = cleanStaff.substring(1).trim()
						}
						changed = true
						break
					}
				}
			}
		}

		const normStaff = normalizeText(cleanStaff)
		const normUser = normalizeText(fullName)

		const staffParts = normStaff.replace(/\./g, ' ').split(/\s+/).filter(p => p.length > 0)
		const userParts = normUser.split(/\s+/).filter(p => p.length > 0)

		if(staffParts.length >= 2) {
			const lastName = staffParts[staffParts.length - 1]
			const initial = staffParts[0]?.[0]
			const hasLastNameMatch = userParts.some(p => p === lastName)
			const hasInitialMatch = !!initial && userParts.some(p => p[0] === initial)
			return hasLastNameMatch && hasInitialMatch
		}
		return normUser.includes(normStaff) || normStaff.includes(normUser)
	}

	const filteredCoursesList = computed(() => {
		let list = coursesList.value

		// filter by 'my courses' if checked
		if (showOnlyMyCourses.value && currentUser.value) {
			list = list.filter(course => isMyCourse(course.staff, currentUser.value))
		}

		// filter by search query
		if (searchQuery.value.trim() !== '') {
			const q = searchQuery.value.toLowerCase().trim()
			list = list.filter(course => {
				return (
					(course.activity || '').toLowerCase().includes(q) ||
					(course.staff || '').toLowerCase().includes(q) ||
					(course.location || '').toLowerCase().includes(q) ||
					(course.type || '').toLowerCase().includes(q) ||
					(course.day || '').toLowerCase().includes(q)
				)
			})
		}

		return list
	})

	function hasResponseData(error: unknown): error is { response: { data: { error?: string } } } {
		return typeof error === 'object'
			&& error !== null
			&& 'response' in error
			&& typeof (error as { response?: unknown }).response === 'object'
			&& (error as { response?: unknown }).response !== null
			&& 'data' in ((error as { response: { data?: unknown } }).response)
	}

	async function submitForm() {
		if (!fileInput.value?.files?.length) {
			uploadStatus.value = "Please select a file!"
			return
		}

		const file = fileInput.value.files[0]
		
		const formData = new FormData()
		formData.append('file', file!)

		try {
			uploadStatus.value = "Uploading..."
			const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
				headers: {
					'Content-Type': 'multipart/form-data'
				}
			})

			console.log("User:", response.data.user)
			if(response.data.user) {
				currentUser.value = response.data.user
			}

			console.log("Total extracted data:", response.data)
			const rawData = response.data?.data || response.data || {}
			const extractedData = rawData.courses || []

			coursesList.value = extractedData.map((course: any) => {
				let start = '08:00'
				let end = '10:00'
				if(course.time && course.time.includes('-')) {
					const parts = course.time.split('-')
					start = parts[0].trim()
					end = parts[1].trim()
				}

				// if backend sent "8" instead of "08:00", for example
				if(!start.includes(':')) {
					start = start.padStart(2, '0') + ':00'
				}
				if(!end.includes(':')) {
					end = end.padStart(2, '0') + ':00'
				}

				const lowerType = (course.type || '').toLowerCase().trim()
				let mappedType = 'Curs' // default type if no match found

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
					duration_hours: calculateDuration(start, end)
				}
			})
			console.log("Extracted courses:", coursesList.value)

			uploadStatus.value = "File uploaded successfully!"
		} catch (error: unknown) {
			uploadStatus.value = "Error occurred while uploading."
			if (hasResponseData(error)) {
				console.error("Server Error Message:", error.response.data.error)
			} else {
				console.error("Upload Error:", error)
			}
		}
	}

</script>

<template>
	<div :class="$style.formContainer">
		<h2>Upload a timetable .xlsx file</h2>
		<p>Please select an Excel file to extract the timetable data.</p>
		
		<form method="post" enctype="multipart/form-data" @submit.prevent="submitForm" :class="$style.form">
			<div :class="$style.inputGroup">
				<label for="file"><strong>File:</strong></label>
				<input id="file" name="file" type="file" accept=".xlsx" ref="fileInput" />
			</div>
			<button type="submit" class="button primary">Upload</button>
		</form>
		
		<div v-if="uploadStatus" :class="$style.status">
			<p>{{ uploadStatus }}</p>
		</div>

		<!-- navigate to next step button -->
		<div v-if="coursesList.length > 0" style="display: flex; justify-content: flex-end; margin-top: 16px;">
			<button type="button" @click="navigateToNextStep" class="button primary">Next: Timetable View &rarr;</button>
		</div>

		<!-- output th interactive list only if we have courses to show-->
		<div v-if="coursesList.length > 0" :class="$style.coursesContainer">

			<div :class="$style.tableHeader">
				<h3>Edit extracted courses:</h3>
				
				<div :class="$style.headerActions">
					<!-- search bar -->
						<div :class="$style.inputGroup">
						<input
							type="text"
							v-model="searchQuery"
							placeholder="Search by name, staff, group..."
							:class="$style.searchInput"
						/>
						</div>
						<!-- my courses checkbox -->
						<label v-if="currentUser" :class="$style.inputGroup">
						<input type="checkbox" v-model="showOnlyMyCourses" />
						<span>Show only my courses ({{ currentUser }})</span>
						</label>
				</div>
			</div>

			<!-- scrollable table container-->
			<div :class="$style.tableWrapper">
				<table :class="$style.table">
					<thead>
						<tr>
							<th>Activity Name</th>
							<th>Type</th>
							<th>Staff</th>
							<th>Location</th>
							<th>Day</th>
							<th>Start Time</th>
							<th>End Time</th>
							<th>Duration (hours)</th>
							<th>Actions</th>
						</tr>
					</thead>
					<tbody>
						<!-- iterate over courses-->
						<tr v-for="(course, index) in filteredCoursesList" :key="index">
							<!-- if this row is being edited, show input fields-->
							<template v-if="editingIndex === getOriginalIndex(index)">
								<td><input type="text" v-model="editForm.activity"/></td>

								<td>
									<select v-model="editForm.type">
										<option v-for="t in availableTypes" :key="t" :value="t">{{ t }}</option>
									</select>
								</td>

								<td><input type="text" v-model="editForm.staff"/></td>
								<td><input type="text" v-model="editForm.location"/></td>

								<td>
									<select v-model="editForm.day">
										<option v-for="d in availableDays" :key="d" :value="d">{{ d }}</option>
									</select>
								</td>

								<td>
									<select v-model="editForm.start_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
									</select>
								</td>

								<td>
									<select v-model="editForm.end_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
									</select>
								</td>

								<td><input type="number" v-model="editForm.duration_hours" readonly disabled/></td>

								<td :class="$style.actionCells">
									<button type="button" @click="saveEdit" class="button primary">Save</button>
									<button type="button" @click="cancelEdit" class="button">Cancel</button>
								</td>
							</template>

							<!-- else show standard text-->
							<template v-else>
								<td>{{ course.activity }}</td>
								<td>{{ course.type }}</td>
								<td>{{ course.staff }}</td>
								<td>{{ course.location }}</td>
								<td>{{ course.day }}</td>
								<td>{{ course.start_time }}</td>
								<td>{{ course.end_time }}</td>
								<td>{{ course.duration_hours }}</td>
								<td :class="$style.actionsCells">
									<button type="button" @click="startEdit(index)" class="button">Edit</button>
									<button type="button" @click="deleteCourse(index)" class="button error">Delete</button>
								</td>
							</template>
						</tr>

						<!-- add new course row-->
						<tr>
							<td><input type="text" v-model="newCourse.activity" placeholder="New course name..."/></td>
							<td>
								<select v-model="newCourse.type">
									<option v-for="t in availableTypes" :key="t" :value="t">{{ t }}</option>
								</select>
							</td>
							<td><input type="text" v-model="newCourse.staff" placeholder="New staff name..."/></td>
							<td><input type="text" v-model="newCourse.location" placeholder="New location..."/></td>
							<td>
								<select v-model="newCourse.day">
									<option v-for="d in availableDays" :key="d" :value="d">{{ d }}</option>
								</select>
							</td>
							<td>
								<select v-model="newCourse.start_time" @change="updateNewCourseDuration">
									<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
								</select>
							</td>
							<td>
								<select v-model="newCourse.end_time" @change="updateNewCourseDuration">
									<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
								</select>
							</td>
							<td><input type="number" v-model="newCourse.duration_hours" readonly disabled/></td>
							<td>
								<button type="button" @click="addCourse" class="button success">Add Course</button>
							</td>
						</tr>
					</tbody>
				</table>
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

.form {
	display: flex;
	flex-direction: column;
	gap: 16px;
	margin-top: 16px;
}

.inputGroup {
	display: flex;
	align-items: center;
	gap: 12px;
}

.status {
	margin-top: 24px;
	padding: 16px;
	background-color: var(--color-background-dark, #f5f5f5);
	border-radius: var(--border-radius-large, 8px);
	overflow-x: auto;
}

.coursesContainer {
    margin-top: 32px;
    width: 100%;
}

.table {
    width: max-content;
    border-collapse: collapse;
    margin-top: 0; 
}

.table th, .table td {
    text-align: left;
    padding: 8px 12px; /* 8px top/bottom, 12px left/right */
    border-bottom: 1px solid var(--color-border, #ccc);
}

.table th {
    background-color: var(--color-background-dark, #f5f5f5);
    position: sticky;
    top: 0;
    z-index: 10;
    box-shadow: 0 1px 0 var(--color-border, #ccc);
}

.table input, .table select {
    width: 100%;
    max-width: 120px;
    padding: 6px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: 4px;
}

.actionsCells {
    display: flex;
    gap: 8px;
    flex-wrap: nowrap;
}

.tableWrapper {
    max-height: 400px;
    overflow-y: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 4px);
}

.table th:last-child,
.table td:last-child {
    white-space: nowrap;
    width: 150px;
}

.tableHeader {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 12px;
}

.tableHeader h3 {
    margin: 0;
}

.toggleWrapper {
    display: flex;
    align-items: center;
    gap: 8px;
    font-weight: bold;
    cursor: pointer;
    padding: 8px 12px;
    background-color: var(--color-background-dark, #f5f5f5);
    border-radius: var(--border-radius-large, 8px);
    border: 1px solid var(--color-border, #ccc);
}

.toggleWrapper input[type="checkbox"] {
    cursor: pointer;
    width: 16px;
    height: 16px;
}

.headerActions {
    display: flex;
    align-items: center;
    gap: 16px;
}

.searchInput {
    padding: 8px 12px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    width: 250px;
    background-color: var(--color-main-background, #fff);
}

</style>
