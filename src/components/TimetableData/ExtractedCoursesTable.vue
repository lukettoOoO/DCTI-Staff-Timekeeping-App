<!-- This is the table where the extracted activities are displayed.
	Using this table, the user can add/delete/claim/unclaim activities to further be processed by the calendar.
	The user can also search activities and filter them by staff member or claimed status.
-->
<script setup lang="ts">
import { ref, computed } from 'vue'
import { activityTypeGroups, availableHours, daysOfWeek } from '../../constants/activities'
import { calculateDuration, isMyCourse, normalizeText } from '../../utils/activityUtils'
import type { Course } from '../../utils/activityUtils'
import { showInfoToast, showSuccessToast, showWarningToast } from '../../utils/toastUtils'

// these are the props that are passed to this component by the parent component (TimetableData.vue)
const props = defineProps<{
	coursesList: Course[]
	currentUser: string
}>()

// these are the emits that are sent to the parent component (TimetableData.vue)
const emit = defineEmits(['update:coursesList'])

// these are the internal state variables for the coursesList (two-way binding with parent)
const internalCourses = computed<Course[]>({
	get: () => props.coursesList,
	set: (val) => emit('update:coursesList', val),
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
	duration_hours: 2,
})
const showOnlyMyCourses = ref<boolean>(false) // if the user wants to see only their claimed courses
const selectedStaffFilter = ref<string>('') // selected staff filter for large department timetables
const searchQuery = ref<string>('') // the search query for filtering activities

/**
 * Counts Unicode combining diacritical marks in a display label so diacritic-bearing
 * staff spellings (e.g. "V. Stângaciu") are preferred over ASCII fallbacks ("V. Stangaciu").
 * @param label - Raw staff name label.
 * @return Number of combining diacritic marks in the decomposed string.
 */
function countDiacriticMarks(label: string): number {
	const matches = label.normalize('NFD').match(/[\u0300-\u036f]/g)
	return matches ? matches.length : 0
}

/**
 * Produces a normalized, case- and diacritic-insensitive key for deduplicating staff names.
 * @param label - Staff name string.
 * @return Normalized comparison key.
 */
function normalizeStaffFilterKey(label: string): string {
	return normalizeText(label).replace(/\s+/g, ' ').trim()
}

// unique extracted staff names (deduplicated case- and diacritic-insensitively, preferring diacritics)
const uniqueStaffOptions = computed(() => {
	const staffByKey = new Map<string, string>()
	for (const course of internalCourses.value) {
		const label = (course.original_staff ?? course.staff ?? '').replace(/\s+/g, ' ').trim()
		if (label === '') {
			continue
		}
		const key = normalizeStaffFilterKey(label)
		const existing = staffByKey.get(key)
		if (existing === undefined) {
			staffByKey.set(key, label)
		} else {
			const candidateDiacritics = countDiacriticMarks(label)
			const existingDiacritics = countDiacriticMarks(existing)
			if (
				candidateDiacritics > existingDiacritics
				|| (candidateDiacritics === existingDiacritics && existing === existing.toLowerCase() && label !== label.toLowerCase())
			) {
				staffByKey.set(key, label)
			}
		}
	}
	return Array.from(staffByKey.values()).sort((a, b) => {
		if (a.toLowerCase() === 'unknown') return 1
		if (b.toLowerCase() === 'unknown') return -1
		return a.localeCompare(b, 'ro')
	})
})

// computed variable that filters the coursesList based on showOnlyMyCourses, selectedStaffFilter, and searchQuery
const filteredCoursesList = computed(() => {
	let list = internalCourses.value // get the list of courses from the props

	// filter the list to show only the courses claimed for the current user (works even if displayName is empty)
	if (showOnlyMyCourses.value) {
		list = list.filter(course => course.claimed === true)
	}

	// filter the list by selected staff member (case- and diacritic-insensitive match)
	if (selectedStaffFilter.value !== '') {
		const selectedKey = normalizeStaffFilterKey(selectedStaffFilter.value)
		list = list.filter((course) => {
			const originalKey = normalizeStaffFilterKey(course.original_staff ?? course.staff ?? '')
			const currentKey = normalizeStaffFilterKey(course.staff ?? '')
			return originalKey === selectedKey || currentKey === selectedKey
		})
	}

	// filter the list based on the search query
	if (searchQuery.value.trim() !== '') {
		const q = normalizeText(searchQuery.value).trim()
		list = list.filter((course) => {
			return (
				normalizeText(course.activity || '').includes(q)
				|| normalizeText(course.staff || '').includes(q)
				|| normalizeText(course.location || '').includes(q)
				|| normalizeText(course.type || '').includes(q)
				|| normalizeText(course.day || '').includes(q)
			)
		})
	}

	return list
})

/**
 * Gets the original index of a filtered activity list item to match with coursesList array indices.
 * @param filteredIndex - The index of the activity in the filtered list.
 * @return The original index of the activity in internalCourses, or -1 if not found.
 */
function getOriginalIndex(filteredIndex: number): number {
	const targetCourse = filteredCoursesList.value[filteredIndex]
	return internalCourses.value.findIndex(course => course === targetCourse)
}

/**
 * Parses a "HH:MM" string and returns the hour as an integer.
 * @param timeString - Time string in "HH:MM" format.
 * @return Parsed integer hour, or 0 if empty.
 */
function parseHour(timeString?: string): number {
	if (!timeString) return 0
	return parseInt(timeString.split(':')[0] ?? '0', 10)
}

/**
 * Checks if the activity overlaps with any of the user's claimed activities on the same day.
 * @param day - The day of the week.
 * @param startHour - The start hour of the activity.
 * @param endHour - The end hour of the activity.
 * @param excludeIndex - The index of the activity to exclude from the check (default: -1).
 * @return Boolean indicating if the activity overlaps with any already claimed activity.
 */
function checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1): boolean {
	// filter the activities currently claimed by the user
	const myCourses = internalCourses.value.filter((c, idx) => c.claimed === true && idx !== excludeIndex)

	// check if the activity overlaps with any of the user's claimed activities on the same day
	for (const c of myCourses) {
		if (c.day !== day) {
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
function updateEditDuration(): void {
	editForm.value.duration_hours = calculateDuration(editForm.value.start_time, editForm.value.end_time)
}

/**
 * Updates the duration of the new course that is being added.
 */
function updateNewCourseDuration(): void {
	newCourse.value.duration_hours = calculateDuration(newCourse.value.start_time, newCourse.value.end_time)
}

/**
 * Deletes the activity from the list of activities.
 * It automatically updates the activity list for the parent component.
 * @param index - The filtered index of the activity to delete.
 */
function deleteCourse(index: number): void {
	const realIndex = getOriginalIndex(index) // get the original index of the activity to delete
	if (realIndex !== -1) { // if the activity is found
		const updated = [...internalCourses.value] // create a copy of the internal courses list
		updated.splice(realIndex, 1) // remove the activity from the copied list
		internalCourses.value = updated // update the internal courses list (the parent component will be updated automatically)
		showInfoToast('Activity removed from import list.') // show a Nextcloud toast notification
	}
}

/**
 * Starts the edit mode for the activity at the specified index.
 * @param index - The filtered index of the activity to edit.
 */
function startEdit(index: number): void {
	const realIndex = getOriginalIndex(index)
	if (realIndex !== -1) {
		editingIndex.value = realIndex
		editForm.value = { ...internalCourses.value[realIndex] }
	}
}

/**
 * Cancels the edit mode for any activity that is being edited.
 */
function cancelEdit(): void {
	editingIndex.value = null
	editForm.value = {}
}

/**
 * Saves the edited activity.
 * It first checks if the edit form is valid and if the start time is before the end time.
 * If valid, it updates the activity in the internal courses list and cancels edit mode.
 */
function saveEdit(): void {
	if (editingIndex.value !== null) {
		const originalCourse = internalCourses.value[editingIndex.value]

		// check if the original activity still exists
		if (!originalCourse) {
			editingIndex.value = null
			editForm.value = {}
			showWarningToast('Original activity not found.')
			return
		}

		// validate times
		if (editForm.value.start_time && editForm.value.end_time) {
			const startHour = parseHour(editForm.value.start_time)
			const endHour = parseHour(editForm.value.end_time)
			if (startHour >= endHour) {
				showWarningToast('Start time must be before end time.')
				return
			}
		}

		// merge the edited values with the original ones and refresh duration
		const updatedCourse: Course = {
			...originalCourse,
			...editForm.value,
			duration_hours: calculateDuration(editForm.value.start_time ?? originalCourse.start_time, editForm.value.end_time ?? originalCourse.end_time),
		}

		// update the list of activities
		const updated = [...internalCourses.value]
		updated[editingIndex.value] = updatedCourse
		internalCourses.value = updated
		editingIndex.value = null
		editForm.value = {}
		showSuccessToast('Activity updated.')
	}
}

/**
 * Adds a new course to the list of activities.
 * It first checks if the new course is valid (activity and staff are not empty and start time is before end time).
 * If the new course is valid, it adds it to the internal courses list and resets the new course form.
 */
function addCourse(): void {
	const activityName = (newCourse.value.activity ?? '').trim()
	const staffName = (newCourse.value.staff ?? '').trim() || props.currentUser

	// validation
	if (!activityName || !staffName) {
		showWarningToast('Activity name and staff name are required.')
		return
	}

	const day = newCourse.value.day || 'Monday'
	const startTime = newCourse.value.start_time || '08:00'
	const endTime = newCourse.value.end_time || '10:00'
	const startHour = parseHour(startTime)
	const endHour = parseHour(endTime)
	if (startHour >= endHour) {
		showWarningToast('Start time must be before end time.')
		return
	}

	const shouldClaim = !props.currentUser || isMyCourse(staffName, props.currentUser)
	const overlapsClaimed = shouldClaim && checkOverlap(day, startHour, endHour)

	const createdCourse: Course = {
		activity: activityName,
		staff: staffName,
		original_staff: staffName,
		location: (newCourse.value.location ?? '').trim(),
		type: newCourse.value.type || 'Curs',
		day,
		start_time: startTime,
		end_time: endTime,
		duration_hours: calculateDuration(startTime, endTime),
		claimed: shouldClaim && !overlapsClaimed,
	}

	// update the list of activities
	const updated = [...internalCourses.value]
	updated.push(createdCourse)
	internalCourses.value = updated
	if (overlapsClaimed) {
		showWarningToast(`Activity "${activityName}" was added unclaimed because it overlaps with another course already selected for import.`)
	} else {
		showSuccessToast(`Activity "${activityName}" added to the list.`)
	}

	// reset the new course form
	newCourse.value = {
		activity: '',
		staff: '',
		location: '',
		type: 'Curs',
		day: 'Monday',
		start_time: '08:00',
		end_time: '10:00',
		duration_hours: 2,
	}
}

/**
 * Claims the activity for the current user.
 * It first checks if the activity overlaps with any of the user's already claimed activities on the same day.
 * If there is no overlap, it marks `claimed = true` (preserving `original_staff`) and shows a toast notification.
 * @param course - The course to claim.
 * @param index - The filtered index of the activity to claim.
 */
function claimCourse(course: Course, index: number): void {
	// check if activity exists
	const realIndex = getOriginalIndex(index)
	if (realIndex === -1) {
		showWarningToast('Activity not found.')
		return
	}

	// check for overlap with other claimed activities
	const startHour = parseHour(course.start_time)
	const endHour = parseHour(course.end_time)
	if (checkOverlap(course.day, startHour, endHour, realIndex)) {
		showWarningToast('You cannot claim this activity: it overlaps with another course already selected for import.')
		return
	}

	// update the list of activities with an explicit claimed flag so AD users without displayName also import properly
	const updated = [...internalCourses.value]
	const target = updated[realIndex]
	if (target) {
		updated[realIndex] = {
			...target,
			original_staff: target.original_staff ?? target.staff,
			claimed: true,
			staff: props.currentUser || target.staff,
		}
	}
	internalCourses.value = updated
	showSuccessToast(`Activity "${course.activity}" marked for import.`)
}

/**
 * Unclaims a previously claimed course and restores its original parsed staff label.
 * @param course - The course to unclaim.
 * @param index - The filtered index of the activity to unclaim.
 */
function unclaimCourse(course: Course, index: number): void {
	const realIndex = getOriginalIndex(index)
	if (realIndex === -1) {
		showWarningToast('Activity not found.')
		return
	}

	const updated = [...internalCourses.value]
	const target = updated[realIndex]
	if (target) {
		updated[realIndex] = {
			...target,
			claimed: false,
			staff: target.original_staff ?? target.staff,
		}
	}
	internalCourses.value = updated
	showInfoToast(`Activity "${course.activity}" removed from your import selection.`)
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
				<p>You can edit/claim/unclaim the extracted courses before saving them to your calendar. You can also add new courses to the list.</p>
				<p :class="$style.infoText">
					ⓘ <strong>Info:</strong> This is a temporary list. Your claimed courses will be automatically saved to the calendar after you press the "Next: Timetable View" button.
					Courses that match your name in the timetable have been automatically marked as claimed.
					You can toggle <strong>Claim</strong> / <strong>Unclaim</strong> on any activities manually.
					When you are finished, click "Next: Timetable View" to see your schedule.
				</p>
			</div>

			<!-- search and filter actions -->
			<div :class="$style.headerActions">
				<!-- quick staff filter dropdown for large department timetables -->
				<select
					v-model="selectedStaffFilter"
					aria-label="Filter by staff member"
					:class="$style.staffSelect">
					<option value="">
						All staff members ({{ uniqueStaffOptions.length }})
					</option>
					<option v-for="staffName in uniqueStaffOptions" :key="staffName" :value="staffName">
						{{ staffName }}
					</option>
				</select>

				<!-- text search filter input -->
				<div :class="$style.inputGroup">
					<input
						v-model="searchQuery"
						type="text"
						placeholder="Search by name, staff, location..."
						:class="$style.searchInput">
				</div>

				<!-- checkbox to filter only current user's claimed courses (works even without displayName) -->
				<label :class="$style.inputGroup" style="cursor: pointer;">
					<input v-model="showOnlyMyCourses" type="checkbox">
					<span style="white-space: nowrap;">
						Show only claimed{{ currentUser ? ` (${currentUser})` : '' }}
					</span>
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
						<th :class="$style.colType">
							Type
						</th>
						<th>Staff</th>
						<th :class="$style.colLocation">
							Location
						</th>
						<th :class="$style.colDay">
							Day
						</th>
						<th :class="$style.colInterval">
							Interval
						</th>
						<th :class="$style.colDuration">
							Duration (h)
						</th>
						<th :class="$style.colActions">
							Actions
						</th>
					</tr>
				</thead>
				<!-- table rows displaying courses -->
				<tbody>
					<!-- render each course in the filtered list -->
					<tr
						v-for="(course, index) in filteredCoursesList"
						:key="`${course.activity}_${course.day}_${course.start_time}_${index}`"
						:class="course.claimed ? $style.claimedRow : ''">
						<!-- display input form if the course is being edited -->
						<template v-if="editingIndex === getOriginalIndex(index)">
							<td><input v-model="editForm.activity" type="text"></td>

							<td>
								<select v-model="editForm.type">
									<optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
										<option v-for="t in group.options" :key="t" :value="t">
											{{ t }}
										</option>
									</optgroup>
								</select>
							</td>

							<td><input v-model="editForm.staff" type="text"></td>
							<td><input v-model="editForm.location" type="text"></td>

							<td>
								<select v-model="editForm.day">
									<option v-for="d in daysOfWeek" :key="d" :value="d">
										{{ d }}
									</option>
								</select>
							</td>

							<td>
								<div :class="$style.intervalInputs">
									<select v-model="editForm.start_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">
											{{ h }}
										</option>
									</select>
									<span>–</span>
									<select v-model="editForm.end_time" @change="updateEditDuration">
										<option v-for="h in availableHours" :key="h" :value="h">
											{{ h }}
										</option>
									</select>
								</div>
							</td>

							<td>
								<input
									v-model="editForm.duration_hours"
									type="number"
									readonly
									disabled>
							</td>

							<td :class="$style.actionsCellWrapper">
								<div :class="$style.actionsCells">
									<button
										type="button"
										class="button primary"
										title="Save"
										@click="saveEdit">
										Save
									</button>
									<button
										type="button"
										class="button"
										title="Cancel"
										@click="cancelEdit">
										Cancel
									</button>
								</div>
							</td>
						</template>

						<!-- display standard row if the course is not being edited -->
						<template v-else>
							<!-- title tooltip displays full name if text is truncated by css -->
							<td :title="course.activity" :class="$style.truncateCell">
								<span v-if="course.claimed" :class="$style.claimedBadge" title="Selected for import">&#10003;</span>
								{{ course.activity }}
							</td>
							<td>{{ course.type }}</td>
							<td :title="course.staff" :class="$style.truncateCell">
								{{ course.staff }}
							</td>
							<td :title="course.location" :class="$style.truncateCell">
								{{ course.location }}
							</td>
							<td>{{ course.day }}</td>
							<td>{{ course.start_time }} - {{ course.end_time }}</td>
							<td>{{ course.duration_hours }}</td>
							<td :class="$style.actionsCellWrapper">
								<div :class="$style.actionsCells">
									<button type="button" class="button" @click="startEdit(index)">
										Edit
									</button>

									<!-- toggle Claim / Unclaim using explicit claimed state -->
									<button
										v-if="course.claimed !== true"
										type="button"
										class="button primary"
										@click="claimCourse(course, index)">
										Claim
									</button>
									<button
										v-else
										type="button"
										class="button secondary"
										title="Remove from your import selection"
										@click="unclaimCourse(course, index)">
										Unclaim
									</button>

									<button type="button" class="button error" @click="deleteCourse(index)">
										Delete
									</button>
								</div>
							</td>
						</template>
					</tr>

					<!-- row serving as form for adding a new course -->
					<tr>
						<td><input v-model="newCourse.activity" type="text" placeholder="New course name..."></td>
						<td>
							<select v-model="newCourse.type">
								<optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
									<option v-for="t in group.options" :key="t" :value="t">
										{{ t }}
									</option>
								</optgroup>
							</select>
						</td>
						<td><input v-model="newCourse.staff" type="text" :placeholder="currentUser || 'New staff name...'"></td>
						<td><input v-model="newCourse.location" type="text" placeholder="New location..."></td>
						<td>
							<select v-model="newCourse.day">
								<option v-for="d in daysOfWeek" :key="d" :value="d">
									{{ d }}
								</option>
							</select>
						</td>
						<td>
							<div :class="$style.intervalInputs">
								<select v-model="newCourse.start_time" @change="updateNewCourseDuration">
									<option v-for="h in availableHours" :key="h" :value="h">
										{{ h }}
									</option>
								</select>
								<span>–</span>
								<select v-model="newCourse.end_time" @change="updateNewCourseDuration">
									<option v-for="h in availableHours" :key="h" :value="h">
										{{ h }}
									</option>
								</select>
							</div>
						</td>
						<td>
							<input
								v-model="newCourse.duration_hours"
								type="number"
								readonly
								disabled>
						</td>
						<td :class="$style.actionsCellWrapper">
							<div :class="$style.actionsCells">
								<button type="button" class="button success" @click="addCourse">
									Add Course
								</button>
							</div>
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
	margin-top: 24px;
	width: 100%;
}

/* header flex container */
.tableHeader {
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: flex-start;
	margin-bottom: 16px;
	gap: 16px 24px;
}

.headerTextContent {
	flex: 1;
	min-width: 280px;
}

.headerTextContent h3 {
	margin: 0;
}

.infoText {
	color: var(--color-text-maxcontrast, #666);
	font-size: 13px;
	margin-top: 4px;
	line-height: 1.4;
}

/* actions container aligning filters horizontally */
.headerActions {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	gap: 12px 16px;
}

/* staff quick-filter select & text search input styles */
.staffSelect,
.searchInput {
	padding: 8px 12px;
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
}

.staffSelect {
	max-width: 230px;
}

.searchInput {
	width: 240px;
}

/* layout grouping for labels and checkboxes */
.inputGroup {
	display: flex;
	align-items: center;
	gap: 8px;
}

/* outer table wrapper for vertical and horizontal scroll fallbacks */
.tableWrapper {
	max-height: 440px;
	overflow-y: auto;
	overflow-x: auto;
	scrollbar-gutter: stable;
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 4px);
	position: relative;
	background-color: var(--color-main-background, #fff);
}

/* inner table element spacing */
.table {
	width: 100%;
	border-collapse: collapse;
	margin-top: 0;
}

/* standard table header and cell formatting */
.table th, .table td {
	text-align: start;
	padding: 8px 10px;
	border-bottom: 1px solid var(--color-border, #ccc);
	font-size: 13px;
	white-space: nowrap;
	color: var(--color-main-text, #222);
	vertical-align: middle;
}

/* apply ellipsis truncation only to display text columns so inputs/selects stay clean */
.truncateCell {
	max-width: 170px;
	overflow: hidden;
	text-overflow: ellipsis;
}

.colType {
	width: 96px;
}

.colLocation {
	width: 115px;
}

.colDay {
	width: 96px;
}

.colInterval {
	width: 118px;
}

.colDuration {
	width: 82px;
}

.colActions {
	width: 1%;
	min-width: 215px;
}

/* full-row tint highlighting courses selected for import */
.claimedRow td {
	background-color: var(--color-primary-light, rgba(0, 130, 201, 0.08));
}

/* bright emerald checkmark indicator badge inside claimed rows (visible in Light & Dark mode) */
.claimedBadge {
	display: inline-flex;
	align-items: center;
	justify-content: center;
	width: 17px;
	height: 17px;
	border-radius: 50%;
	background-color: #22c55e;
	color: #ffffff;
	font-size: 11px;
	font-weight: 900;
	margin-inline-end: 5px;
	vertical-align: middle;
	box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.22), 0 1px 3px rgba(0, 0, 0, 0.25);
	text-shadow: 0 1px 1px rgba(0, 0, 0, 0.28);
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
	max-width: none;
	box-sizing: border-box;
	margin: 0;
	padding: 6px 8px;
	border: 1px solid var(--color-border, #ccc);
	border-radius: 4px;
	background-color: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
}

/* flex container for start/end hour dropdowns */
.intervalInputs {
	display: flex;
	gap: 4px;
	align-items: center;
}

.intervalInputs select {
	min-width: 78px;
}

.actionsCellWrapper {
	white-space: nowrap;
}

/* ensure right-most action buttons (Edit + Unclaim + Delete) never clip against the vertical scrollbar */
.table .colActions,
.table .actionsCellWrapper {
	padding-inline-end: 16px;
}

/* compact table action buttons so Edit + Unclaim + Delete fit cleanly on 13" screens */
.actionsCells {
	display: flex;
	gap: 6px;
	align-items: center;
}

.actionsCells button {
	margin: 0;
	padding-inline: 10px;
}

/* keep Edit / Unclaim buttons visually distinct from the tinted claimed row background */
.claimedRow .actionsCells button:not(:global(.primary)):not(:global(.error)) {
	background-color: var(--color-main-background, #fff);
	border: 1px solid var(--color-border-dark, #b8b8b8);
}

.claimedRow .actionsCells button:not(:global(.primary)):not(:global(.error)):hover {
	background-color: var(--color-background-hover, #eaeaea);
}
</style>
