<!-- This is the table where the extracted activities are displayed.
    Using this table, the user can add/delete/claim activities to further be processed by the calendar.
    The user can also search activities and filter them to find only the ones that belong to theirself.
-->
<script setup lang="ts">
import { ref, computed } from 'vue'
import { activityTypeGroups, availableHours, daysOfWeek } from '../../constants/activities'
import { calculateDuration, isMyCourse, normalizeText } from '../../utils/activityUtils'
import type { Course } from '../../utils/activityUtils'
import { showToast } from '../../utils/toastUtils'

// these are the props that are passed to this component by the parent component (TimetableData.vue)
const props = defineProps<{
    coursesList: Course[],
    currentUser: string
}>()

// these are the emits that are sent to the parent component (TimetableData.vue)
const emit = defineEmits(['update:coursesList'])

// these are the internal state variables for the coursesList
const internalCourses = computed({
    get: () => props.coursesList,
    set: (val) => emit('update:coursesList', val)
})

const editingIndex = ref<number | null>(null) // holds the index of the course that is currently being edited
const editForm = ref<Partial<Course>>({}) // holds the form data for the course that is currently being edited
const newCourse = ref<Partial<Course>>({ // holds the form data for the new course that is being added
    activity: '', 
    staff: '', 
    location: '', 
    type: 'Curs',
    day: 'Monday', 
    start_time: '08:00',
    end_time: '10:00',
    duration_hours: 2 
})
const showOnlyMyCourses = ref<boolean>(false) // if the user wants to see only their courses
const searchQuery = ref<string>('') // the search query for filtering activities

// computed variable that filters the coursesList based on the showOnlyMyCourses and searchQuery variables
const filteredCoursesList = computed(() => {
    let list = internalCourses.value // get the list of courses from the props

    // filter the list to show only the courses of the current user
    if (showOnlyMyCourses.value && props.currentUser) {
        list = list.filter(course => isMyCourse(course.staff, props.currentUser))
    }

    // filter the list based on the search query
    if (searchQuery.value.trim() !== '') {
        const q = normalizeText(searchQuery.value).trim()
        list = list.filter(course => {
            return (
                normalizeText(course.activity || '').includes(q) ||
                normalizeText(course.staff || '').includes(q) ||
                normalizeText(course.location || '').includes(q) ||
                normalizeText(course.type || '').includes(q) ||
                normalizeText(course.day || '').includes(q)
            )
        })
    }

    return list
})

/**
 * Gets the original index of a filtered activity list item to match with coursesList array indices.
 * @param fileredIndex the index of the activity in the filtered list
 * @returns the original index of the activity in the filtered list
 */
function getOriginalIndex(fileredIndex: number): number {
    const targetCourse = filteredCoursesList.value[fileredIndex]
    return internalCourses.value.findIndex(course => course === targetCourse)
}

/**
 * Parses a "HH:MM" string and returns the hour as an integer.
 */
function parseHour(timeString?: string): number {
    if (!timeString) return 0
    return parseInt(timeString.split(':')[0] ?? '0', 10)
}

/**
 * Checks if the activity overlaps with any of the user's activities on the same day.
 * @param day the day of the week
 * @param startHour the start hour of the activity
 * @param endHour the end hour of the activity
 * @param excludeIndex the index of the activity to exclude from the check (default: -1)
 * @returns boolean indicating if the activity overlaps with any of the user's activities
 */
function checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1): boolean {
    // filter the activities for the current user
    const myCourses = internalCourses.value.filter((c, idx) => isMyCourse(c.staff, props.currentUser) && idx !== excludeIndex)

    // check if the activity overlaps with any of the user's activities on the same day
    for (const c of myCourses) {
        if(c.day !== day) {
            continue
        }

        const cStart = parseHour(c.start_time)
        const cEnd = parseHour(c.end_time)

        if (startHour < cEnd && endHour > cStart) {
            return true
        }
    }
    return false
}

/**
 * Updates the duration of the course that is currently being edited.
 */
function updateEditDuration() {
    editForm.value.duration_hours = calculateDuration(editForm.value.start_time, editForm.value.end_time)
}

/**
 * Updates the duration of the new course that is being added.
 */
function updateNewCourseDuration() {
    newCourse.value.duration_hours = calculateDuration(newCourse.value.start_time, newCourse.value.end_time)
}

/**
 * Delete the activity from the list of activities. 
 * It automatically updates the activity list for the parent component.
 * @param index the index of the activity to delete
 */
function deleteCourse(index: number) {
    const realIndex = getOriginalIndex(index) // get the original index of the activity to delete
    if(realIndex !== -1) { // if the activity is found
        const updated = [...internalCourses.value] // create a copy of the internal courses list
        updated.splice(realIndex, 1) // remove the activity from the copied list
        internalCourses.value = updated // update the internal courses list (the parent component will be updated automatically)
        showToast("Activity deleted.") // show a toast notification
    }
}

/**
 * Starts the edit mode for the activity at the specified index.
 * @param index the index of the activity to edit
 */
function startEdit(index: number) {
    const realIndex = getOriginalIndex(index)
    if(realIndex !== -1) {
        editingIndex.value = realIndex
        editForm.value = { ...internalCourses.value[realIndex] }
    }
}

/**
 * Cancels the edit mode for any activity that is being edited.
 */
function cancelEdit() {
    editingIndex.value = null
    editForm.value = {}
}

/**
 * Saves the edited activity.
 * It first checks if the edit form is valid and if the activity overlaps with any of the user's activities on the same day.
 * If the activity is valid and does not overlap with any of the user's activities, it updates the activity in the internal courses list and cancels the edit mode.
 */
function saveEdit() {
    if(editingIndex.value !== null) {
        const originalCourse = internalCourses.value[editingIndex.value]

        // check if the original activity still exists
        if (!originalCourse) {
            editingIndex.value = null
            editForm.value = {}
            showToast("Original activity not found.")
            return
        }

        // validate times
        if (editForm.value.start_time && editForm.value.end_time) {
            const startHour = parseHour(editForm.value.start_time)
            const endHour = parseHour(editForm.value.end_time)
            if (startHour >= endHour) {
                showToast("Start time must be before end time!")
                return
            }
        }

        // merge the edited values with the original ones
        const updatedCourse = { ...originalCourse, ...editForm.value } as Course

        // update the list of activities
        const updated = [...internalCourses.value]
        updated[editingIndex.value] = updatedCourse
        internalCourses.value = updated
        editingIndex.value = null
        editForm.value = {}
        showToast("Activity updated.")
    }
}

/**
 * Adds a new course to the list of activities.
 * It first checks if the new course is valid (activity and staff are not empty and start time is before end time).
 * If the new course is valid, it adds it to the internal courses list and resets the new course form.
 */
function addCourse() {
    // validation
    if (newCourse.value.activity && newCourse.value.staff) {
        const startHour = parseHour(newCourse.value.start_time)
        const endHour = parseHour(newCourse.value.end_time)
        if (startHour >= endHour) {
            showToast("Start time must be before end time!")
            return
        }
        
        // update the list of activities
        const updated = [...internalCourses.value]
        updated.push(newCourse.value as Course)
        internalCourses.value = updated

        // reset the new course form
        newCourse.value = { activity: '', staff: '', location: '', type: 'Curs', day: 'Monday', start_time: '08:00', end_time: '10:00', duration_hours: 2 }
    }
    else {
        showToast("Activity and staff are required!")
    }
}

/**
 * Claims the activity for the current user.
 * It first checks if the activity overlaps with any of the user's activities on the same day.
 * If the course does not overlap with any of the user's activities, it updates the course's staff to the current user and shows a toast notification.
 * @param course the course to claim
 * @param index the index of the activity to claim
 */
function claimCourse(course: Course, index: number) {
    // check if activity exists
    const realIndex = getOriginalIndex(index)
    if (realIndex === -1) {
        showToast("Activity not found!")
        return
    }

    // check for overlap with other claimed activities
    const startHour = parseHour(course.start_time)
    const endHour = parseHour(course.end_time)
    if (checkOverlap(course.day, startHour, endHour, realIndex)) {
        alert("You cannot claim this activity! It overlaps with a course you already have in your schedule for that day and time.")
        return
    }

    // update the list of activities
    const updated = [...internalCourses.value]
    const target = updated[realIndex]
    if (target) {
        target.staff = props.currentUser
    }
    internalCourses.value = updated
    showToast(`Activity "${course.activity}" was assigned to you.`);
}
</script>

<template>
	<!-- main container for extracted courses -->
	<div :class="$style.coursesContainer">
		<!-- table header section with search and filter controls -->
		<div :class="$style.tableHeader">
			<!-- text content and user guide instructions -->
			<div :class="$style.headerTextContent">
				<h3>Extracted Courses</h3>
				<p>You can edit/claim the extracted courses before saving them to your calendar. You can also add new courses to the list.</p>
				<p style="color: #888; font-size: 13px; margin-top: 4px; line-height: 1.4;">
					ⓘ <strong>Info:</strong> This is a temporary list. Your courses will be automatically saved to the calendar after you press the "Next: Timetable View" button.
					Courses that match your name in the timetable have been automatically marked as yours.
					You can claim (<strong>Claim</strong>) any activities if they belong to you.
					When you are finished, click "Next: Timetable View" to see your schedule.
				</p>
			</div>

			<!-- search and filter actions -->
			<div :class="$style.headerActions">
				<!-- text search filter input -->
				<div :class="$style.inputGroup">
					<input
						type="text"
						v-model="searchQuery"
						placeholder="Search by name, staff, location..."
						:class="$style.searchInput"
					/>
				</div>
				<!-- checkbox to filter only current user's courses -->
				<label v-if="currentUser" :class="$style.inputGroup">
					<input type="checkbox" v-model="showOnlyMyCourses" />
					<span style="white-space: nowrap;">Show only my courses ({{ currentUser }})</span>
				</label>
			</div>
		</div>

		<!-- scrollable table wrapper -->
		<div :class="$style.tableWrapper">
			<table :class="$style.table">
				<!-- table column headers -->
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
				<!-- table rows displaying courses -->
				<tbody>
					<!-- render each course in the filtered list -->
					<tr v-for="(course, index) in filteredCoursesList" :key="index">
						<!-- display input form if the course is being edited -->
						<template v-if="editingIndex === getOriginalIndex(index)">
							<td><input type="text" v-model="editForm.activity"/></td>

							<td>
								<select v-model="editForm.type">
									<optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
										<option v-for="t in group.options" :key="t" :value="t">{{ t }}</option>
									</optgroup>
								</select>
							</td>

							<td><input type="text" v-model="editForm.staff"/></td>
							<td><input type="text" v-model="editForm.location"/></td>

							<td>
								<select v-model="editForm.day">
									<option v-for="d in daysOfWeek" :key="d" :value="d">{{ d }}</option>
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

						<!-- display standard row if the course is not being edited -->
						<template v-else>
							<!-- title tooltip displays full name if text is truncated by css -->
							<td :title="course.activity">{{ course.activity }}</td>
							<td>{{ course.type }}</td>
							<td :title="course.staff">{{ course.staff }}</td>
							<td>{{ course.location }}</td>
							<td>{{ course.day }}</td>
							<td>{{ course.start_time }} - {{ course.end_time }}</td>
							<td>{{ course.duration_hours }}</td>
							<td :class="$style.actionsCells">
								<button type="button" @click="startEdit(index)" class="button">Edit</button>

								<!-- claim button visible only for other or unknown staff -->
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

					<!-- row serving as form for adding a new course -->
					<tr>
						<td><input type="text" v-model="newCourse.activity" placeholder="New course name..."/></td>
						<td>
							<select v-model="newCourse.type">
								<optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
									<option v-for="t in group.options" :key="t" :value="t">{{ t }}</option>
								</optgroup>
							</select>
						</td>
						<td><input type="text" v-model="newCourse.staff" placeholder="New staff name..."/></td>
						<td><input type="text" v-model="newCourse.location" placeholder="New location..."/></td>
						<td>
							<select v-model="newCourse.day">
								<option v-for="d in daysOfWeek" :key="d" :value="d">{{ d }}</option>
							</select>
						</td>
						<td style="display:flex; gap:4px; align-items:center;">
							<select v-model="newCourse.start_time" @change="updateNewCourseDuration">
								<option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
							</select>
							<span>–</span>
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
</template>

<style module>
/* main container layout */
.coursesContainer {
    margin-top: 32px;
    width: 100%;
}

/* header flex container */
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

/* actions container aligning filters horizontally */
.headerActions {
    display: flex;
    align-items: center;
    gap: 16px;
}

/* text search input styles */
.searchInput {
    padding: 8px 12px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    width: 250px;
    background-color: var(--color-main-background, #fff);
}

/* layout grouping for labels and checkboxes */
.inputGroup {
    display: flex;
    align-items: center;
    gap: 12px;
}

/* outer table wrapper for vertical and horizontal scroll fallbacks */
.tableWrapper {
    max-height: 400px;
    overflow-y: auto;
    overflow-x: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 4px);
    position: relative;
}

/* inner table element spacing */
.table {
    width: max-content;
    min-width: 100%;
    border-collapse: collapse;
    margin-top: 0; 
}

/* standard table header and cell formatting with ellipsis text truncation */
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

/* sticky layout for the first column (activity name) */
.table th:first-child,
.table td:first-child {
    position: sticky;
    left: 0;
    z-index: 6;
    background-color: var(--color-main-background, #fff);
    box-shadow: 2px 0 4px rgba(0,0,0,0.08);
    max-width: 160px;
}

/* sticky layout for the table header row */
.table th {
    background-color: var(--color-background-dark, #f5f5f5);
    position: sticky;
    top: 0;
    z-index: 10;
    box-shadow: 0 1px 0 var(--color-border, #ccc);
}

/* form controls custom styling inside table cells */
.table input, .table select {
    width: 100%;
    max-width: 120px;
    padding: 6px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: 4px;
}

/* sticky layout for the last column (actions) */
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

/* overlay fix for intersecting sticky headers */
.table thead th:first-child,
.table thead th:last-child {
    background-color: var(--color-background-dark, #f5f5f5);
    z-index: 12;
}

/* flex action buttons cell alignment */
.actionsCells {
    display: flex;
    gap: 4px;
    align-items: center;
}
</style>
