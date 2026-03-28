<script setup lang="ts">
	import NcAppContent from '@nextcloud/vue/components/NcAppContent'
	import NcContent from '@nextcloud/vue/components/NcContent'
	import { ref } from 'vue'
	import axios from '@nextcloud/axios'
	import { generateOcsUrl, generateUrl } from '@nextcloud/router'

	interface Course {
		activity: string
		staff: string
		location: string
		type: string
	}

	const fileInput = ref<HTMLInputElement | null>(null)
	const uploadStatus = ref('')

	// course list extracted from the uploaded Excel file
	const coursesList = ref<Course[]>([])
	const editingIndex = ref<number | null>(null)
	const editForm = ref<Partial<Course>>({})
	const newCourse = ref<Partial<Course>>({ activity: '', staff: '', location: '', type: 'c' })

	// delete course from the list
	function deleteCourse(index: number) {
		coursesList.value.splice(index, 1)
	}

	function startEdit(index: number) {
		editingIndex.value = index
		// clone the course data to avoid direct mutation while editing
		editForm.value = { ...coursesList.value[index] }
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
			console.log("Total extracted data:", response.data)
			const rawData = response.data?.data || response.data || {}
			const extractedData = rawData.courses || []
			coursesList.value = extractedData.filter((item: any) => item.type && item.type.toLowerCase() === 'c')
			console.log("Extracted courses:", coursesList.value)

			uploadStatus.value = "File uploaded successfully!"
		} catch (error) {
			uploadStatus.value = "Error occurred while uploading."
			console.error(error)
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
					<h3>Courses</h3>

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
								<tr v-for="(course, index) in coursesList" :key="index">
									<!-- if this row is being edited, show input fields-->
									<template v-if="editingIndex === index">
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

</style>
