<script setup lang="ts">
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
		id?: number
	}

	const availableTypeGroups = [
        {
            label: 'Categoria A I',
            options: ['Curs', 'Seminar', 'Laborator', 'Proiect']
        },
        {
            label: 'Categoria A II',
            options: ['Îndrumare doctoranzi', 'Consultații', 'Evaluare', 'Pregătire pentru activitatea didactică']
        },
        {
            label: 'Categoria B',
            options: ['Documentare pentru cercetare', 'Documentare oportunități de finanțare proiecte', 'Elaborare de cercetare', 'Proiecte de cercetare']
        },
        {
            label: 'Categoria C',
            options: ['Implicare neremunerată în problematica societății', 'Gestiune cooperări internaționale', 'Alte activități']
        },
        {
            label: 'Deplasare',
            options: ['Deplasare internă', 'Deplasare externă']
        },
        {
            label: 'Întreruperi și altele',
            options: ['Nu se aplică', 'Concediu de odihnă', 'Concediu medical', 'Concediu fără salariu', 'Concediu creștere copil', 'Concediu de maternitate', 'Absențe nemotivate']
        }
    ]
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

	const emit = defineEmits(['goToView', 'fileUploaded']) // emit an event to navigate to the next step (TimetableView) or to notify parent component that file was uploaded and courses data is ready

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

	// helper function to calculate duration in hours based on start and end time strings in format "HH:mm"
	function calculateDuration(start?: string, end?: string): number {
		if(!start || !end) return 0
		const startHour = parseInt(start.split(':')[0] ?? '0', 10)
		const endHour = parseInt(end.split(':')[0] ?? '0', 10)
		return Math.max(0, endHour - startHour)
	}

	// check if a given time interval overlaps with any of the current user's courses, excluding a specific index (used when editing a course to exclude itself from the check)
	function checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1): boolean {
		const myCourses = coursesList.value.filter((c, idx) => isMyCourse(c.staff, currentUser.value) && idx !== excludeIndex)

		for (const c of myCourses) {
			if(c.day !== day) 
				continue

			const cStart = parseInt(c.start_time.split(':')[0] ?? '0', 10)
			const cEnd = parseInt(c.end_time.split(':')[0] ?? '0', 10)

			if (startHour < cEnd && endHour > cStart) {
				return true
			}
		}
		return false
	}

	function updateEditDuration() {
		editForm.value.duration_hours = calculateDuration(editForm.value.start_time, editForm.value.end_time)
	}

	function updateNewCourseDuration() {
		newCourse.value.duration_hours = calculateDuration(newCourse.value.start_time, newCourse.value.end_time)
	}

	// since the displayed list of courses can be filtered and searched, a way to get the original index of a course in the main coursesList based on its index in the filteredCoursesList is needed
	function getOriginalIndex(fileredIndex: number): number {
		const targetCourse = filteredCoursesList.value[fileredIndex]
		return coursesList.value.findIndex(course => course === targetCourse)
	}
		
	// delete a course from the list and if it has an id (meaning it was saved in the database), also delete it from the database
	async function deleteCourse(index: number) {
		const realIndex = getOriginalIndex(index)
		if(realIndex !== -1) {
			const courseToDelete = coursesList.value[realIndex]
			if (!courseToDelete) {
				return
			}

			if (courseToDelete.id) {
				try {
					await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${courseToDelete.id}`))
				} catch (error: any) {
					const msg = error.response?.data?.error || error.message || 'Unknown error'
					console.error("failed to delete from db", msg)
					alert("Database deletion failed! Error: " + msg)
					return
				}
			}
			coursesList.value.splice(realIndex, 1)
			showToast("Activity deleted.")
		}
	}

	// start editing a course by setting the editingIndex to the course's index and populating the editForm with the course's data
	function startEdit(index: number) {
		const realIndex = getOriginalIndex(index)
		if(realIndex !== -1) {
			editingIndex.value = realIndex
			// clone the course data to avoid direct mutation while editing
			editForm.value = { ...coursesList.value[realIndex] }
		}
	}
	
	// save the edited course, updating the coursesList and if the course belongs to the current user, also save it to the database
	// if after editing the course no longer belongs to the user, delete it from the database if it has an id
	async function saveEdit() {
		if(editingIndex.value !== null) {
			const originalCourse = coursesList.value[editingIndex.value]
			if (!originalCourse) {
				// if the original cannot be found, cancel edit gracefully
				editingIndex.value = null
				editForm.value = {}
				showToast("Original activity not found.")
				return
			}

			// validate that start time is before end time
			if (editForm.value.start_time && editForm.value.end_time) {
				const startHour = parseInt(editForm.value.start_time.split(':')[0] ?? '0', 10)
				const endHour = parseInt(editForm.value.end_time.split(':')[0] ?? '0', 10)
				if (startHour >= endHour) {
					showToast("Start time must be before end time!")
					return
				}
			}

			// create an updated course object by merging the original course with the edited fields from the form
			const updatedCourse = { ...originalCourse, ...editForm.value } as Course

			// if after edit course belongs to current user, save it to db
			if (isMyCourse(updatedCourse.staff, currentUser.value)) {
				try {
					const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), updatedCourse)
					if (resp.data && resp.data.success) {
						updatedCourse.id = resp.data.activity_id // update id
					}
				} catch (error: any) {
					const msg = error.response?.data?.error || error.message || 'Unknown error'
					console.error("Error saving modified activity", msg)
					alert("Could not add activity to database! Error: " + msg)
					return
				}
			} 
			// if no longer mine, delete from db
			else if (originalCourse.id) {
				try {
					await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${originalCourse.id}`))
					updatedCourse.id = undefined
				} catch (error) {
					console.error("Error deleting activity from database!", error)
				}
			}

			coursesList.value[editingIndex.value] = updatedCourse
			editingIndex.value = null
			editForm.value = {}
			showToast("Activity updated.")
		}
	}

	// cancel edit
	function cancelEdit() {
		editingIndex.value = null
		editForm.value = {}
	}

	// add a new course to the list and if it belongs to the current user, also save it to the database
	function addCourse() {
		if (newCourse.value.activity && newCourse.value.staff) {
			// validate that start time is before end time
			const startHour = parseInt(newCourse.value.start_time?.split(':')[0] ?? '0', 10)
			const endHour = parseInt(newCourse.value.end_time?.split(':')[0] ?? '0', 10)
			if (startHour >= endHour) {
				showToast("Start time must be before end time!")
				return
			}
			coursesList.value.push(newCourse.value as Course)
			newCourse.value = { activity: '', staff: '', location: '', type: 'Curs', day: 'Monday', start_time: '08:00', end_time: '10:00', duration_hours: 2 }
		}
	}

	// claim a course that is unknown or doesn't belong to current logged in staff
	async function claimCourse(course: Course, index: number) {
		const realIndex = getOriginalIndex(index)
		if (realIndex === -1) return

		// extract hours to verify overlap
		const startHour = parseInt(course.start_time.split(':')[0] ?? '0', 10)
		const endHour = parseInt(course.end_time.split(':')[0] ?? '0', 10)

		// check overlap
		if (checkOverlap(course.day, startHour, endHour, realIndex)) {
			alert("You cannot claim this activity! It overlaps with a course you already have in your schedule for that day and time.")
			return
		}

		try {
			// merge
			const courseToSave = {
				...course,
				staff: currentUser.value
			}

			const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), courseToSave)

			if(response.data && response.data.success) {
				const target = coursesList.value[realIndex]
				if (target) {
					target.staff = currentUser.value
					target.id = response.data.activity_id
				}
				showToast(`Activity "${course.activity}" was added to your calendar.`);
			}
		} catch (error: any) {
			const msg = error.response?.data?.error || error.message || 'Unknown error'
			console.error("error at claiming: ", msg)
			alert("Could not claim activity! Error: " + msg);
		}
	}

	function normalizeText(text: string) {
		// remove accents and convert to lowercase for better name matching
		return text.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase()
	}

	// function to determine if a course belongs to the current logged-in user by comparing the staff name in the course with the user's display name, 
	// using some normalization to account for common variations in how names are written in timetables
	function isMyCourse(staffName: string, fullName: string): boolean {
		if(!staffName || !fullName) return false

		let cleanStaff = staffName.toLowerCase().trim()
		const titles = ['prof', 'conf', 'acad', 'drd', 's.l', 's.i', 'ș.l', 'ș.i', 'c.d', 's l', 's i', 'ș l', 'ș i', 'sl', 'si', 'as', 'dr', 'cd']
		
		// iteratively remove known titles from the beginning of the staff name to try to get to the core name for better matching, 
		// since some timetables include titles and some don't, and users might not include them in their display name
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

		// if the staff name has multiple parts, require that the user's display name contains both the last name and the initial of the first name for a match
		const staffParts = normStaff.replace(/\./g, ' ').split(/\s+/).filter(p => p.length > 0)
		const userParts = normUser.split(/\s+/).filter(p => p.length > 0)

		// if there are at least 2 parts in the staff name, it's likely in "First Last" format, so check for both last name and first initial in the user's display name for a match to avoid false positives
		if(staffParts.length >= 2) {
			const lastName = staffParts[staffParts.length - 1]
			const initial = staffParts[0]?.[0]
			const hasLastNameMatch = userParts.some(p => p === lastName)
			const hasInitialMatch = !!initial && userParts.some(p => p[0] === initial)
			return hasLastNameMatch && hasInitialMatch
		}
		// if the staff name is just one part, check if it's included in the user's display name or vice versa for a match, to account for cases where only the last name is provided in the timetable or when the user's display name is just their last name
		return normUser.includes(normStaff) || normStaff.includes(normUser)
	}

	// computed property to get the list of courses filtered based on the search query and the "show only my courses" toggle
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

	// returns true when error is an Axios-style HTTP error with response.data, so it is safe to read error.response.data (for ex. error.response.data.error)
	function hasResponseData(error: unknown): error is { response: { data: { error?: string } } } {
		return typeof error === 'object'
			&& error !== null
			&& 'response' in error
			&& typeof (error as { response?: unknown }).response === 'object'
			&& (error as { response?: unknown }).response !== null
			&& 'data' in ((error as { response: { data?: unknown } }).response)
	}

	// handles the Excel upload: sends the file to the server, reads returned user and course data, 
	// normalizes times/types and computes durations, fills `coursesList`, 
	// auto-assigns non-overlapping courses that match the current user (showing a toast), 
	// emits `fileUploaded`, and updates `uploadStatus` / logs errors on failure
	async function submitForm() {
		if (!fileInput.value?.files?.length) {
			uploadStatus.value = "Please select a file!"
			return
		}

		const file = fileInput.value.files[0]
		
		// using FormData to send the file in a multipart/form-data POST request to the backend, which allows for easier handling of file uploads on the server side compared to sending the file as base64 or in the request body directly
		const formData = new FormData()
		formData.append('file', file!)

		// the backend will return the extracted courses and the detected user from the timetable (if any) in the response, which are then used to populate the coursesList and currentUser in this component, so that the user can review/edit/claim the extracted courses before proceeding to the timetable view
		try {
			uploadStatus.value = "Uploading... (this may take a few moments)"
			const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
				headers: {
					// setting the content type to multipart/form-data is important for the backend to correctly parse the incoming file upload request, and using FormData automatically sets the correct content type with the necessary boundary, so it is included here to ensure proper handling of the file upload on the server side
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

			// normalize the extracted data: ensure times are in "HH:mm" format, map types to a standard set, calculate duration in hours, and fill the coursesList with the processed data, which will then be displayed in the interactive table for the user to review and edit before saving to their calendar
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



		const myCoursesIndices: number[] = []
        const myCoursesToSave: Course[] = []

		// automatically assign courses that match the current user's name and don't overlap with already assigned courses, 
		// to save the user some time in claiming their courses, and show a toast with the number of courses that were auto-assigned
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
		<br></br>
		<div style="display: flex; align-items: center; gap: 12px;">
			<h2 style="margin: 0;">Upload a timetable .xlsx file</h2>
			<button type="button" class="button" @click="showInfoModal = true" title="Timetable Format Info" style="padding: 4px 10px; border-radius: 50%; font-weight: bold; font-size: 14px;">
				ⓘ
			</button>
		</div>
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
               <div :class="$style.headerTextContent">
                    <h3>Extracted Courses</h3>
                    <p>You can edit/claim the extracted courses before saving them to your calendar.</p>
                    <p style="color: #888; font-size: 13px; margin-top: 4px; line-height: 1.4;">
                        ⓘ <strong>Info:</strong> This is a temporary list. Your courses will be automatically saved to the calendar after you press the "Next: Timetable View" button.
                        Courses that match your name in the timetable have been automatically marked as yours.
                        You can claim (<strong>Claim</strong>) the Unknown activities if they belong to you.
                        When you are finished, click "Next: Timetable View" to see your final schedule.
                    </p>
                </div>

                <div :class="$style.headerActions">
                    <div :class="$style.inputGroup">
                        <input
                            type="text"
                            v-model="searchQuery"
                            placeholder="Search by name, staff, location..."
                            :class="$style.searchInput"
                        />
                    </div>
                    <label v-if="currentUser" :class="$style.inputGroup">
                        <input type="checkbox" v-model="showOnlyMyCourses" />
                        <span style="white-space: nowrap;">Show only my courses ({{ currentUser }})</span>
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
							<th>Interval</th>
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
										<optgroup v-for="group in availableTypeGroups" :key="group.label" :label="group.label">
											<option v-for="t in group.options" :key="t" :value="t">{{ t }}</option>
										</optgroup>
									</select>
								</td>

								<td><input type="text" v-model="editForm.staff"/></td>
								<td><input type="text" v-model="editForm.location"/></td>

								<td>
									<select v-model="editForm.day">
										<option v-for="d in availableDays" :key="d" :value="d">{{ d }}</option>
									</select>
								</td>

								<td style="display:flex; gap:4px; align-items:center;">
									<select v-model="editForm.start_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
									</select>
									<span>–</span>
									<select v-model="editForm.end_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
									</select>
								</td>

								<td><input type="number" v-model="editForm.duration_hours" readonly disabled/></td>

								<td :class="$style.actionsCells">
									<button type="button" @click="saveEdit" class="button primary" title="Save">Save</button>
									<button type="button" @click="cancelEdit" class="button" title="Cancel">Cancel</button>
								</td>
							</template>

							<!-- else show standard text-->
							<template v-else>
								<td :title="course.activity">{{ course.activity }}</td>
								<td>{{ course.type }}</td>
								<td :title="course.staff">{{ course.staff }}</td>
								<td>{{ course.location }}</td>
								<td>{{ course.day }}</td>
								<td>{{ course.start_time }} - {{ course.end_time }}</td>
								<td>{{ course.duration_hours }}</td>
								<td :class="$style.actionsCells">
									<button type="button" @click="startEdit(index)" class="button">Edit</button>

									<button
										v-if="!isMyCourse(course.staff, currentUser) || course.staff === 'Unknown'"
										type="button"
										@click="claimCourse(course, index)"
										class="button primary"
									>
										Claim
									</button>

									<button type="button" @click="deleteCourse(index)" class="button error">Delete</button>
								</td>
							</template>
						</tr>

						<!-- add new course row-->
						<tr>
							<td><input type="text" v-model="newCourse.activity" placeholder="New course name..."/></td>
							<td>
								<select v-model="newCourse.type">
									<optgroup v-for="group in availableTypeGroups" :key="group.label" :label="group.label">
										<option v-for="t in group.options" :key="t" :value="t">{{ t }}</option>
									</optgroup>
								</select>
							</td>
							<td><input type="text" v-model="newCourse.staff" placeholder="New staff name..."/></td>
							<td><input type="text" v-model="newCourse.location" placeholder="New location..."/></td>
							<td>
								<select v-model="newCourse.day">
									<option v-for="d in availableDays" :key="d" :value="d">{{ d }}</option>
								</select>
							</td>
							<td style="display:flex; gap:4px; align-items:center;">
								<select v-model="editForm.start_time" @change="updateEditDuration">
									<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
								</select>
								<span>–</span>
								<select v-model="editForm.end_time" @change="updateEditDuration">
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

		<!-- Info Modal -->
		<div v-if="showInfoModal" :class="$style.modalOverlay">
			<div :class="$style.modalContent">
				<h3 style="margin-top: 0;">Ideal Timetable Format</h3>
				<p style="font-size: 14px; line-height: 1.5; margin-bottom: 12px;">
					To ensure the timetable data is extracted correctly and completely, please use the following format for the activities in your Excel file:
				</p>
				<div style="background: var(--color-background-dark, #27272e); padding: 12px; border-radius: 6px; border: 1px solid var(--color-border, #444); font-family: monospace; margin-bottom: 16px;">
					[Activity Name] ([Type]) [Staff Name], [Other details] sala [Location]
				</div>
				<ul style="font-size: 14px; line-height: 1.5; padding-left: 20px;">
					<li><strong>Activity Name:</strong> E.g., "Baze de Date", "Introducere in Programare".</li>
					<li><strong>Type:</strong> Must be inside parentheses. E.g., <code>(c)</code>, <code>(s)</code>, <code>(l)</code>, <code>(p)</code>, <code>(curs)</code>, <code>(seminar)</code>.</li>
					<li><strong>Staff Name:</strong> The name of the teacher (titles like "prof.", "ș.l." are filtered out automatically).</li>
					<li><strong>Location:</strong> Ideally preceded by the word "sala" or "room" (e.g., <code>sala SPM101</code>, <code>sala A101</code>).</li>
				</ul>
				<p style="font-size: 14px; font-weight: bold; margin-top: 16px;">Examples:</p>
				<ul style="font-size: 13px; line-height: 1.5; padding-left: 20px; color: #aaa;">
					<li>Introducere in Programare (c) Popescu Ion, sapt 1-7, sala A101</li>
					<li>Baze de Date (s) Ionescu Maria sala SPM101</li>
					<li>Sisteme de Operare (curs) Munteanu Vasile, luni 10-12 sala P14</li>
				</ul>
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
    min-width: 100%;
    border-collapse: collapse;
    margin-top: 0; 
}

.table th, .table td {
    text-align: left;
    padding: 4px 8px;
    border-bottom: 1px solid var(--color-border, #ccc);
    font-size: 13px;
    white-space: nowrap;
    max-width: 180px;
    overflow: hidden;
    text-overflow: ellipsis;
}

.table th:first-child,
.table td:first-child {
    position: sticky;
    left: 0;
    z-index: 6;
    background-color: var(--color-main-background, #fff);
    box-shadow: 2px 0 4px rgba(0,0,0,0.08);
    max-width: 160px;
    overflow: hidden;
    text-overflow: ellipsis;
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
    gap: 4px;
    align-items: center;
}

.tableWrapper {
    max-height: 400px;
    overflow-y: auto;
    overflow-x: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 4px);
    position: relative;
}

.table th:last-child,
.table td:last-child {
    position: sticky;
    right: 0;
    z-index: 6;
    background-color: var(--color-main-background, #fff);
    box-shadow: -2px 0 4px rgba(0,0,0,0.08);
    white-space: nowrap;
    width: auto;
    max-width: none;
    overflow: visible;
    padding-right: 24px;
}

.table thead th:first-child,
.table thead th:last-child {
    background-color: var(--color-background-dark, #f5f5f5);
    z-index: 12;
}

.tableHeader {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    margin-bottom: 16px;
    gap: 24px;
}

.tableHeader h3 {
    margin: 0;
}

.headerTextContent {
    flex: 1;
}

.headerTextContent h3 {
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

.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.6);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 500px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 12px rgba(0,0,0,0.4);
}
</style>
