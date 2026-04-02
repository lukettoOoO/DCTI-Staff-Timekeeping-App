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
		time: string
		duration_hours: number
	}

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
		type: 'c', 
		day: '', 
		time: '', 
		duration_hours: 1 })
	const currentUser = ref<string>('')
	const showOnlyMyCourses = ref<boolean>(false)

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
			newCourse.value = { activity: '', staff: '', location: '', type: 'c' }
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
		if (!showOnlyMyCourses.value || !currentUser.value) {
			return coursesList.value
		}
		return coursesList.value.filter(course => isMyCourse(course.staff, currentUser.value))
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
			coursesList.value = extractedData.filter((item: any) => item.type && item.type.toLowerCase() === 'c')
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
	<NcContent app-name="dctistafftimekeepingapp">
		<NcAppContent :class="$style.content">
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

				<!-- output th interactive list only if we have courses to show-->
				<div v-if="coursesList.length > 0" :class="$style.coursesContainer">

					<div :class="$style.tableHeader">
						<h3>Courses</h3>

						<label v-if="currentUser" :class="$style.inputGroup">
							<input type="checkbox" v-model="showOnlyMyCourses" />
							<span>Show only my courses ({{ currentUser }})</span>
						</label>
					</div>

					<!-- scrollable table container-->
					<div :class="$style.tableWrapper">
						<table :class="$style.table">
							<thead>
								<tr>
									<th>Course Name</th>
									<th>Staff</th>
									<th>Actions</th>
								</tr>
							</thead>
							<tbody>
								<!-- iterate over courses-->
								<tr v-for="(course, index) in filteredCoursesList" :key="index">
									<!-- if this row is being edited, show input fields-->
									<template v-if="editingIndex === getOriginalIndex(index)">
										<td><input type="text" v-model="editForm.activity"/></td>
										<td><input type="text" v-model="editForm.staff"/></td>
										<td :class="$style.actionCells">
											<button type="button" @click="saveEdit" class="button primary">Save</button>
											<button type="button" @click="cancelEdit" class="button">Cancel</button>
										</td>
									</template>

									<!-- else show standard text-->
									<template v-else>
										<td>{{ course.activity }}</td>
										<td>{{ course.staff }}</td>
										<td :class="$style.actionsCells">
											<button type="button" @click="startEdit(index)" class="button">Edit</button>
											<button type="button" @click="deleteCourse(index)" class="button error">Delete</button>
										</td>
									</template>
								</tr>

								<!-- add new course row-->
								<tr>
									<td><input type="text" v-model="newCourse.activity" placeholder="New course name..."/></td>
									<td><input type="text" v-model="newCourse.staff" placeholder="New staff name..."/></td>
									<td>
										<button type="button" @click="addCourse" class="button success">Add Course</button>
									</td>
								</tr>
							</tbody>
						</table>
					</div>
				</div> 
			</div>
		</NcAppContent>
	</NcContent>
</template>

<style module>
.content {
	display: flex;
	justify-content: center;
	padding: 40px;
}

.formContainer {
    background-color: var(--color-main-background, #fff);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    max-width: 1000px; 
    width: 100%;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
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
    width: 100%;
    border-collapse: collapse;
    margin-top: 0; 
}

.table th, .table td {
    text-align: left;
    padding: 12px;
    border-bottom: 1px solid var(--color-border, #ccc);
}

.table th {
    background-color: var(--color-background-dark, #f5f5f5);
    position: sticky;
    top: 0;
    z-index: 10;
    box-shadow: 0 1px 0 var(--color-border, #ccc);
}

.table input {
    width: 100%;
    padding: 8px;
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

</style>
