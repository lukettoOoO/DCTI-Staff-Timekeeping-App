<!-- This is the main timetable view, where the user can see and manage their activities in the timekeeping schedule.
	This view also interacts with the database, fetching and saving activities. It handles the logic for drag-and-drop
	for the activity cards and has a function to resize the activity cards.
-->
<script setup lang="ts">
import { ref, onMounted, watch, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { timeSlots } from '../constants/activities' // used for the manual add modal
import { computePeriodHoursSummary, isMyCourse, type Course } from '../utils/activityUtils' // used for course ownership matching, hours summary, and Course type
import { getWeeksForMonth, getWeekKey, isValidTargetDay, getConsecutiveMonths } from '../utils/dateUtils' // used to get the weeks for a month, week keys, check valid days, and calculate consecutive months
import { useCalendarState } from '../composables/useCalendarState' // used to manage the calendar state
import { useActivityInteraction } from '../composables/useActivityInteraction' // used to handle the drag, drop, and resize logic for activities
import CalendarHeader from '../components/TimetableView/CalendarHeader.vue' // handles the calendar header (month, year, week selector)
import CalendarGrid from '../components/TimetableView/CalendarGrid.vue' // handles the calendar grid
import NewModal from '../components/TimetableView/NewModal.vue' // handles the modal for adding/editing activities
import EditScopeModal from '../components/TimetableView/EditScopeModal.vue' // handles the modal for selecting scope (current or all weeks)
import { confirmAction, showErrorToast, showSuccessToast, showWarningToast } from '../utils/toastUtils' // native Nextcloud toast and confirmation dialog helpers

// events sent to the parent App.vue component
const emit = defineEmits([
	'coursesImported', // sent when activities are successfully imported from the previous step into the calendar and into/from the database
	'goToDownload', // sent when the user clicks the download button
	'goToUpload', // sent when the user clicks the upload button
	'update:month', // keeps the selected month synchronized with App.vue across tab switches
	'update:year', // keeps the selected year synchronized with App.vue across tab switches
])

// props received from the parent App.vue component
const props = defineProps({
	courses: {
		type: Array as () => Course[], // array of courses extracted from the timetable
		default: () => [], // default value is an empty array
	},
	user: {
		type: String, // sanitized display name of the currently logged in user
		default: '', // default value is an empty string
	},
	month: {
		type: Number, // persisted calendar month (0-11)
		default: () => new Date().getMonth(),
	},
	year: {
		type: Number, // persisted calendar year
		default: () => new Date().getFullYear(),
	},
})

// all calendar state variables and functions managed by the useCalendarState composable
const {
	currentMonth, // current selected month in the calendar (0-11)
	currentYear, // current selected year in the calendar
	weekOptions, // array of computed week options for the current month
	safeSelectedWeekIndex, // safe selected week index in the calendar (0-based index, clamped to the available week options)
	selectedWeek, // computed selected week from the week options and selected week index
	calendarDays, // array of calendar days for the current week
	validDaysForCurrentWeek, // array of valid days for the current week
	monthOptions, // array of month options for the current year
	yearOptions, // array of year options for the current month
	setMonthYear, // synchronizes month/year when updated by parent App.vue
	handleMonthChange, // handles the month change in the calendar
	handleYearChange, // handles the year change in the calendar
	handleWeekChange, // handles the week change in the calendar
	shiftWeek, // shifts the week by one (crossing month boundaries seamlessly)
	goToToday, // jumps directly to today's year, month, and week
} = useCalendarState({
	initialMonth: props.month,
	initialYear: props.year,
	onPeriodChange: (nextMonth, nextYear) => {
		emit('update:month', nextMonth)
		emit('update:year', nextYear)
	},
})

// synchronize external month/year prop updates from App.vue into the calendar composable
watch(() => [props.month, props.year] as const, ([nextMonth, nextYear]) => {
	setMonthYear(nextMonth, nextYear)
})

// general states
const localCourses = ref<Course[]>([]) // array of all the activities in the calendar and database
const isImporting = ref(false) // state variable used for synchronisation with the database for imports (for blocking the UI when importing the activities from the previous step)
const isSavingActivity = ref(false) // state variable used for synchronisation with the database for saving (blocking the buttons when saving an activity)

// modal and manual add states
const showAddModal = ref(false) // boolean variable used to show/hide the manual add activity modal
const showEditScopeModal = ref(false) // boolean variable used to show/hide the edit scope modal
const editingCourse = ref<Course | null>(null) // keeping track if an activity is being edited or not
const selectedEditScope = ref<'current' | 'all'>('current') // selected edit scope
const isFromDragOrResize = ref(false) // boolean variable used to track if the edit/drag/resize operation was initiated from a drag or resize operation
const newActivity = ref<Partial<Course>>({ // reactive draft object bound to NewModal inputs
	activity: '',
	type: 'Curs',
	location: '',
	day: 'Monday',
	start_time: '08:00',
	end_time: '09:00',
	duration_hours: 1,
})
const courseToDelete = ref<Course | null>(null) // holds the activity pending deletion scope confirmation

// activity card drag, drop, and resize logic composable
const {
	onDragStart, // called when a drag operation starts
	onDrop, // called when a drop operation ends
	handleDragEnd, // called when a drag operation ends
	handleCourseClick, // called when an activity is clicked
	initResize, // called when a resize operation starts
} = useActivityInteraction({
	checkOverlap: (day, startHour, endHour, excludeCourse) => checkOverlap(day, startHour, endHour, excludeCourse), // used to check for overlapping activities, both in the same week and across weeks when applying changes to all weeks
	triggerEditScope: (course) => { // called when an edit operation is triggered for an existing activity
		editingCourse.value = course // setting the course to edit
		newActivity.value = { ...course } // copying the course to edit to the new activity
		isFromDragOrResize.value = true // setting the flag to true to indicate that the edit operation was initiated from a drag or resize operation
		showEditScopeModal.value = true // showing the edit scope modal
	},
})

// calendar activities week mapping helper for the activities in the current selected week in the calendar (to avoid iterating through the whole localCourses array each time)
// a map of the activities in the current week, with the key being a combination of the day and start time of the activity, and the value being the activity itself
// for O(1) lookup time
const currentWeekCoursesMap = computed(() => {
	const currentWeekKey = getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value) // gets the week key for the current week
	const map = new Map<string, Course>() // creates a new map to store the current week's activities
	for (const course of localCourses.value) { // loops through all the activities in the calendar
		if (course.week_key === currentWeekKey) { // checks if the activity is in the current week
			map.set(`${course.day}_${course.start_time}`, course) // adds the activity to the map
		}
	}
	return map
})

// live worked vs statutory normed hours counter for the active week and month (uses fixed + Orthodox holidays)
const hoursSummary = computed(() => {
	return computePeriodHoursSummary(
		localCourses.value,
		currentYear.value,
		currentMonth.value,
		safeSelectedWeekIndex.value,
		false,
	)
})

/**
 * Checks if the new activity will overlap with any existing activities when applied to all weeks (across 6 consecutive months starting from the selected calendar month).
 * @return True if there is an overlap, false otherwise.
 */
function hasOverlapAcrossWeeksWhenApplyingToAll(): boolean {
	// standalone or decoupled occurrence (parent_activity_id == null) updates only itself, never other weeks
	if (editingCourse.value && (editingCourse.value.parent_activity_id === undefined || editingCourse.value.parent_activity_id === null)) {
		return false
	}

	const targetDay = newActivity.value.day || (editingCourse.value ? editingCourse.value.day : '') // gets the target day
	if (!targetDay) {
		return false
	}

	const startHour = parseInt(newActivity.value.start_time?.split(':')[0] ?? '0', 10)
	const endHour = parseInt(newActivity.value.end_time?.split(':')[0] ?? '0', 10)

	// build the set of all weeks where the activity will be applied (6 consecutive months from current selected month)
	const targetWeeks = new Set<string>()
	const targetMonths = getConsecutiveMonths(currentYear.value, currentMonth.value, 6)

	// build the span of weeks over which the edits are being applied based on 6 consecutive months
	for (const { year, month } of targetMonths) {
		const weeks = getWeeksForMonth(year, month)
		for (let w = 0; w < weeks.length; w++) {
			if (isValidTargetDay(year, month, w, targetDay)) {
				targetWeeks.add(getWeekKey(year, month, w))
			}
		}
	}

	// determine what courses to exclude from the overlap check
	// if editing/moving/resizing an existing activity, we exclude only its recurring series or exact decoupled/standalone record
	const excludeIds = new Set<number | string>()
	let parentActivityId: number | string | undefined
	let hasParent = false

	if (editingCourse.value) {
		if (editingCourse.value.parent_activity_id !== undefined && editingCourse.value.parent_activity_id !== null) {
			parentActivityId = editingCourse.value.parent_activity_id // identify the parent activity id of the currently edited activity
			hasParent = true
		}
		if (editingCourse.value.id !== undefined && editingCourse.value.id !== null) {
			excludeIds.add(editingCourse.value.id) // exclude the currently edited activity
		}
	}

	// exclude sibling activities only when sharing the same parent_activity_id, or exact standalone/decoupled identity
	const isSibling = (course: Course): boolean => {
		// if we're not editing an activity, then no activity can be a sibling
		if (!editingCourse.value) {
			return false
		}

		// match by parent_activity_id (or exact id) if part of a recurring series
		if (hasParent) {
			return course.parent_activity_id === parentActivityId
				|| (course.id !== undefined && course.id !== null && excludeIds.has(course.id))
		}

		// standalone or decoupled occurrence (parent_activity_id == null): match strictly by object reference or exact ID
		return course === editingCourse.value
			|| (course.id !== undefined && course.id !== null && excludeIds.has(course.id))
	}

	// check if there is an overlap in any of the target weeks
	for (const course of localCourses.value) {
		// exclude the activity itself (and its other week instances) from the check
		if (isSibling(course)) {
			continue
		}

		// omit activities from different days
		if (course.day !== targetDay) {
			continue
		}

		// omit activities from different weeks (weeks that are not in the consecutive 6 months span)
		if (!course.week_key || !targetWeeks.has(course.week_key)) {
			continue
		}

		const cStart = parseInt(course.start_time.split(':')[0] ?? '0', 10)
		const cEnd = parseInt(course.end_time.split(':')[0] ?? '0', 10)

		// check overlap
		if (startHour < cEnd && endHour > cStart) {
			return true
		}
	}

	return false
}

/**
 * Fetches courses from the database for the server-side authenticated user session and updates the localCourses ref.
 * Runs even when the user's AD displayName is empty.
 */
async function fetchCoursesFromDB(): Promise<void> {
	// sends a GET request to the backend to fetch all the activities for the current session user
	try {
		const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
		if (response.data && response.data.activities) {
			localCourses.value = response.data.activities
		}
	} catch (error) {
		const err = error as { response?: { data?: { error?: string } }; message?: string }
		const msg = err.response?.data?.error || err.message || 'Unknown error'
		console.error('Error fetching activities from database:', msg)
		showErrorToast('Could not fetch activities from database: ' + msg)
	}
}

/**
 * Gets the course at the given day and time slot.
 * @param day - The day of the week (e.g. "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday").
 * @param time - The start time of the activity in HH:MM format (e.g. "08:00", "09:00", "14:00").
 * @return The course at the given day and time slot, or undefined if there is no course at the given day and time slot.
 */
function getCourseAtSlot(day: string, time: string): Course | undefined {
	return currentWeekCoursesMap.value.get(`${day}_${time}`)
}

/**
 * When the user clicks on an empty slot in the calendar, `openAddModal()` is called with the day and start time
 * pre-filled based on the clicked slot, and the end time defaulting to one hour later.
 * Resets `editingCourse` first so a previously cancelled edit never leaks into a new add dialog.
 * @param day - The day of the week (e.g. "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday").
 * @param time - The start time of the activity in HH:MM format (e.g. "08:00", "09:00", "14:00").
 */
function openAddModal(day: string, time: string): void {
	// if there is an existing activity at the selected slot, open the edit modal
	const existingCourse = getCourseAtSlot(day, time)
	if (existingCourse) {
		openEditModal(existingCourse)
		return
	}

	// explicitly clear editing state before initializing a brand new activity
	editingCourse.value = null
	isFromDragOrResize.value = false
	selectedEditScope.value = 'current'

	// calculate the times of the selected slot
	const startHourNum = parseInt(time.split(':')[0] ?? '0', 10)
	const endHourStr = (startHourNum + 1).toString().padStart(2, '0') + ':00'

	// reset with the calculated times for the slot
	newActivity.value = {
		activity: '',
		type: 'Curs',
		location: '',
		day,
		start_time: time,
		end_time: endHourStr,
		duration_hours: 1,
		staff: props.user || '',
	}

	showAddModal.value = true
}

/**
 * When clicking on an existing activity, open the modal with the details of that activity for editing.
 * This function also resets the `newActivity` ref with the details of the activity to be edited.
 * @param course - The course to be edited.
 */
function openEditModal(course: Course): void {
	editingCourse.value = course // keep track of the activity being edited
	isFromDragOrResize.value = false
	selectedEditScope.value = 'current' // default to current week only
	newActivity.value = { ...course } // reset the newActivity ref with the details of the activity to be edited (create a clone)
	showAddModal.value = true // open the edit modal
}

/**
 * Closes the add/edit modal cleanly and resets transient edit/drag state.
 */
function closeAddModal(): void {
	showAddModal.value = false
	editingCourse.value = null
	isFromDragOrResize.value = false
}

/**
 * Checks if there is an overlap between the given time slot and any of the existing activities in the current week.
 * @param day - The day of the week (e.g. "Monday", "Tuesday", "Wednesday", "Thursday", "Friday", "Saturday", "Sunday").
 * @param startHour - The start hour of the time slot (e.g. 8, 9, 10, ..., 21).
 * @param endHour - The end hour of the time slot (e.g. 9, 10, 11, ..., 22).
 * @param excludeCourse - The course to exclude from the overlap check (e.g. the currently edited course).
 * @param targetWeekKey - The key of the week to check (default: the current week key).
 * @return True if there is an overlap, false otherwise.
 */
function checkOverlap(day: string, startHour: number, endHour: number, excludeCourse: Course | null = null, targetWeekKey?: string): boolean {
	// obtain week key
	const weekToCheck = targetWeekKey || getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)

	// check overlaps
	for (const c of localCourses.value) {
		if (c.day === day && c !== excludeCourse && c.week_key === weekToCheck) {
			const cStart = parseInt(c.start_time.split(':')[0] ?? '0', 10)
			const cEnd = parseInt(c.end_time.split(':')[0] ?? '0', 10)

			// if there is an overlap, return true
			if (startHour < cEnd && endHour > cStart) {
				return true
			}
		}
	}
	return false
}

/**
 * Generates a unique parent_activity_id that does not collide with any existing activity in localCourses or the current batch.
 * @param extraUsedIds - Optional set of IDs already allocated in a bulk batch.
 * @return A unique positive integer ID.
 */
function generateUniqueParentId(extraUsedIds?: Set<number>): number {
	const usedIds = new Set<number>()
	for (const course of localCourses.value) {
		if (course.parent_activity_id !== undefined && course.parent_activity_id !== null) {
			usedIds.add(course.parent_activity_id)
		}
	}

	let id: number
	do {
		id = Math.floor(Math.random() * 1000000000) + 1
	} while (usedIds.has(id) || extraUsedIds?.has(id))

	extraUsedIds?.add(id)
	return id
}

/**
 * Persists the new or edited activity to the database by sending a POST request to the backend.
 */
async function persistActivity(): Promise<void> {
	// check if the activity is valid
	if (!newActivity.value.activity || !newActivity.value.type || !newActivity.value.start_time || !newActivity.value.end_time) {
		showWarningToast('Please fill in the activity name, type, and time.')
		return
	}

	const startHour = parseInt(newActivity.value.start_time.split(':')[0] ?? '0', 10)
	const endHour = parseInt(newActivity.value.end_time.split(':')[0] ?? '0', 10)

	if (startHour >= endHour) {
		showWarningToast('The end time must be after the start time.')
		return
	}

	const isEditingStandalone = Boolean(
		editingCourse.value
		&& (editingCourse.value.parent_activity_id === undefined || editingCourse.value.parent_activity_id === null),
	)

	if (selectedEditScope.value === 'current' || isEditingStandalone) {
		if (checkOverlap(newActivity.value.day!, startHour, endHour, editingCourse.value)) {
			showWarningToast('This activity overlaps with an existing one on the selected day.')
			return
		}
	} else if (selectedEditScope.value === 'all') {
		if (hasOverlapAcrossWeeksWhenApplyingToAll()) {
			// prompt user via Nextcloud confirmation dialog before overwriting overlapping slots in other weeks
			const shouldOverwrite = await confirmAction({
				title: 'Overwrite overlapping activities?',
				message: 'This recurring change overlaps with activities scheduled in other weeks. Existing overlapping activities will be replaced.',
				confirmLabel: 'Overwrite & Save',
				cancelLabel: 'Cancel',
				severity: 'warning',
			})
			// if the user confirmed, continue with the activity persistence, otherwise return
			if (!shouldOverwrite) {
				return
			}
		}
	}

	// show loading state
	isSavingActivity.value = true

	try {
		const currentWeekKey = getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)

		// if creating a NEW activity and applying to ALL weeks (spans 6 consecutive months from current selected month)
		if (!editingCourse.value && selectedEditScope.value === 'all') {
			const coursesToBulkSave: Course[] = []
			const targetMonths = getConsecutiveMonths(currentYear.value, currentMonth.value, 6)
			// all recurring activities have the same parent activity id
			const parentActivityId = generateUniqueParentId()

			// build the list based on the recurring activity in the span of 6 consecutive months
			for (const { year, month } of targetMonths) {
				const weeksCount = getWeeksForMonth(year, month).length
				for (let w = 0; w < weeksCount; w++) {
					if (isValidTargetDay(year, month, w, newActivity.value.day!)) {
						const weekKey = getWeekKey(year, month, w)
						coursesToBulkSave.push({
							...newActivity.value,
							id: undefined,
							week_key: weekKey,
							parent_activity_id: parentActivityId,
							edit_scope: 'all',
						} as Course)
					}
				}
			}

			if (coursesToBulkSave.length === 0) {
				showWarningToast('No valid target dates found for the selected day across the next 6 months.')
				return
			}

			// save the new recurring activities in bulk
			await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
			await fetchCoursesFromDB() // resync fresh IDs

			closeAddModal()
			showEditScopeModal.value = false
			showSuccessToast('Recurring activity saved.')
			return
		}

		// save a single activity, or update an existing activity/recurring series
		const payload = {
			...newActivity.value,
			week_key: currentWeekKey,
			edit_scope: isEditingStandalone ? 'current' : selectedEditScope.value,
		}

		// save single activity (or update)
		const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload)

		if (response.data && response.data.success) {
			// always sync freshly from database to prevent any visual UI mismatches
			await fetchCoursesFromDB()
		}

		closeAddModal()
		showEditScopeModal.value = false
		showSuccessToast('Activity saved.')
	} catch (error) {
		const err = error as { response?: { data?: { error?: string } }; message?: string }
		const msg = err.response?.data?.error || err.message || 'Unknown error'
		showErrorToast('Could not save the activity: ' + msg)
		console.error(error)
	} finally {
		isSavingActivity.value = false
	}
}

/**
 * Updates the current edit scope and either calls executeDelete() (if a course is deleted) or persistActivity() (if an activity is being added/edited).
 * @param scope - The scope of the edit operation ('current' or 'all').
 */
async function confirmEditScope(scope: 'current' | 'all'): Promise<void> {
	selectedEditScope.value = scope
	if (courseToDelete.value) {
		await executeDelete(scope)
	} else {
		await persistActivity()
	}
}

/**
 * Deletes an activity (current instance only or whole recurring series) from the database and refreshes the grid.
 * @param scope - Deletion scope ('current' or 'all').
 */
async function executeDelete(scope: 'current' | 'all'): Promise<void> {
	isSavingActivity.value = true
	try {
		const course = courseToDelete.value!
		if (course.id !== undefined && course.id !== null && !String(course.id).startsWith('temp-')) {
			// if course is from the db, delete also from backend
			await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${course.id}&scope=${scope}`))
		}

		// just fetch courses to refresh the grid properly and cleanly sync with backend state
		await fetchCoursesFromDB()

		showEditScopeModal.value = false
		courseToDelete.value = null
		editingCourse.value = null
		showSuccessToast('Activity deleted.')
	} catch (error) {
		const err = error as { response?: { data?: { error?: string } }; message?: string }
		const msg = err.response?.data?.error || err.message || 'Unknown error'
		console.error('Error deleting course:', msg)
		showErrorToast('Could not delete the activity: ' + msg)
	} finally {
		isSavingActivity.value = false
	}
}

/**
 * Closes the edit scope modal, resetting the values of the course that was to be deleted or added/edited.
 */
function cancelEditScope(): void {
	showEditScopeModal.value = false
	if (courseToDelete.value) {
		courseToDelete.value = null
	} else if (isFromDragOrResize.value) {
		isFromDragOrResize.value = false
		editingCourse.value = null
		fetchCoursesFromDB() // revert UI changes from drag/resize
	}
}

/**
 * Deletes the given course and opens the scope selection modal so the user chooses current week or all weeks.
 * @param course - The course to delete.
 * @param event - The event that triggered the deletion (stopped to prevent opening the edit modal).
 */
function deleteCourse(course: Course, event: Event): void {
	// stop propagation to prevent rendering of the edit modal
	event.stopPropagation()

	courseToDelete.value = course
	showEditScopeModal.value = true
}

/**
 * Handles deleting an activity from inside the edit modal.
 */
function handleDeleteFromModal(): void {
	if (editingCourse.value) {
		courseToDelete.value = editingCourse.value
		showAddModal.value = false
		showEditScopeModal.value = true
	}
}

/**
 * Initializes the activities by fetching them from the database and preparing them for display in the calendar.
 * Also handles the initial import of claimed or matching activities from an uploaded Excel timetable across 6 months.
 */
async function initializeCourses(): Promise<void> {
	await fetchCoursesFromDB()

	// activities passed from parent component for initial import of courses from excel sheet
	if (props.courses && props.courses.length > 0) {
		// prefer explicit `claimed` boolean flag; fall back to isMyCourse when `claimed` is omitted
		const myExcelCourses = props.courses.filter((course) => {
			if (course.claimed !== undefined) {
				return course.claimed === true
			}
			return Boolean(props.user) && isMyCourse(course.staff, props.user)
		})

		// if no courses are claimed right now, clear the pending-import flag while preserving extractedCourses in App.vue
		if (myExcelCourses.length === 0) {
			emit('coursesImported')
			return
		}

		isImporting.value = true
		// allow UI to render the loading modal before doing synchronous array operations
		await new Promise(resolve => setTimeout(resolve, 50))

		let skippedCount = 0
		const coursesToBulkSave: Course[] = []

		const targetMonths = getConsecutiveMonths(currentYear.value, currentMonth.value, 6)

		// pre-group existing courses by week for O(1) lookup during bulk generation
		const coursesByWeek = new Map<string, Course[]>()
		for (const c of localCourses.value) {
			const key = c.week_key!
			if (!coursesByWeek.has(key)) coursesByWeek.set(key, []) // create a new entry in the map if missing
			coursesByWeek.get(key)!.push(c) // push the current course into the array associated with the week key
		}

		// map where keys are days of the week and values are valid week keys for that day
		const validWeeksByDay = new Map<string, string[]>()
		const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] // days of the week
		for (const day of daysOfWeek) { // loops through the days of the week
			const weeksForDay: string[] = [] // week keys for the current day
			for (const { year, month } of targetMonths) { // loops through the 6 consecutive months
				const weeksCount = getWeeksForMonth(year, month).length // number of weeks in the current month
				for (let w = 0; w < weeksCount; w++) { // loops through the weeks of the current month
					if (isValidTargetDay(year, month, w, day)) { // check if the day belongs to the month and is not a holiday
						weeksForDay.push(getWeekKey(year, month, w)) // append week key to valid list
					}
				}
			}
			validWeeksByDay.set(day, weeksForDay) // bind computed valid week keys to this weekday
		}

		const batchParentIds = new Set<number>()
		for (const ec of myExcelCourses) {
			const startHour = parseInt(ec.start_time.split(':')[0] ?? '0', 10) // parse start hour integer
			const endHour = parseInt(ec.end_time.split(':')[0] ?? '0', 10) // parse end hour integer
			const parentActivityId = generateUniqueParentId(batchParentIds) // generate unique group ID for the course series

			const targetWeeks = validWeeksByDay.get(ec.day) || [] // get target week keys for the course weekday

			// loops through all valid weeks for the current day, checking for duplicates and overlaps
			for (const weekKey of targetWeeks) {
				const weekCourses = coursesByWeek.get(weekKey) || []

				// verify duplicates
				const isDuplicate = weekCourses.find(c =>
					c.activity === ec.activity
					&& c.type === ec.type
					&& c.location === ec.location
					&& c.day === ec.day
					&& c.start_time === ec.start_time
					&& c.end_time === ec.end_time,
				)

				// verify overlaps
				if (!isDuplicate) {
					let hasOverlap = false
					for (const c of weekCourses) {
						if (c.day === ec.day) {
							const cStart = parseInt(c.start_time.split(':')[0] ?? '0', 10)
							const cEnd = parseInt(c.end_time.split(':')[0] ?? '0', 10)
							if (startHour < cEnd && endHour > cStart) {
								hasOverlap = true
								break
							}
						}
					}

					// skip if overlapping
					if (hasOverlap) {
						skippedCount++
					} else {
						// remove inherited ID to ensure clean database inserts for each week occurrence
						const payload: Course = {
							...ec,
							id: undefined,
							week_key: weekKey,
							parent_activity_id: parentActivityId,
							edit_scope: 'all',
						}
						coursesToBulkSave.push(payload) // add payload to bulk save batch
						// add locally immediately to prevent intra-bulk overlapping
						localCourses.value.push({ ...payload, id: 'temp-' + Math.random() }) // push with temporary UI ID
						weekCourses.push(payload) // push into per-week lookup array
						if (!coursesByWeek.has(weekKey)) {
							coursesByWeek.set(weekKey, weekCourses) // ensure map holds array reference
						}
					}
				}
			}
		}

		// save activities in bulk
		let importSucceeded = true
		if (coursesToBulkSave.length > 0) {
			try {
				const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
				if (resp.data && resp.data.success) {
					// refetch from database to secure actual database IDs instead of temporary ones
					await fetchCoursesFromDB()
					showSuccessToast(`Imported ${coursesToBulkSave.length} activity occurrences into your calendar.`)
				}
			} catch (error) {
				importSucceeded = false
				const err = error as { response?: { data?: { error?: string } }; message?: string }
				const msg = err.response?.data?.error || err.message || 'Unknown error'
				console.error('Error saving courses in bulk:', msg)
				showErrorToast('Could not import some courses: ' + msg)
			}
		}

		if (skippedCount > 0) {
			showWarningToast(`${skippedCount} activity occurrence(s) from Excel were skipped because they overlap with existing activities.`)
		}

		isImporting.value = false
		if (importSucceeded) {
			emit('coursesImported')
		}
	}
}

// when page is loaded, initialize the calendar with the courses of the logged in user
onMounted(() => {
	initializeCourses()
})

/**
 * Opens the add activity modal via the header button with `editingCourse` reset to null and default day/time slots.
 */
function openGenericAddModal(): void {
	editingCourse.value = null // let the modal know we are not in editing mode
	isFromDragOrResize.value = false
	selectedEditScope.value = 'current' // default to current week
	newActivity.value = { // default values for input fields
		activity: '',
		type: 'Curs',
		location: '',
		day: validDaysForCurrentWeek.value[0] || 'Monday',
		start_time: '08:00',
		end_time: '09:00',
		duration_hours: 1,
		staff: props.user || '',
	}
	showAddModal.value = true // show the modal
}

/**
 * Handles the click event on a course in the calendar grid.
 * Calls the shared `handleCourseClick` function with `openEditModal` as the callback.
 * @param course - The course that was clicked on.
 */
function onCourseClick(course: Course): void {
	handleCourseClick(course, openEditModal) // open edit modal
}

/**
 * Resets the calendar by deleting all activities from the database.
 * It first prompts the user via a Nextcloud confirmation dialog and then sends a DELETE request to remove all activities.
 * If the deletion is successful, it updates the localCourses ref.
 */
async function resetCalendar(): Promise<void> {
	const confirmed = await confirmAction({
		title: 'Reset Calendar?',
		message: 'This will permanently delete all activities from your personal calendar.',
		confirmLabel: 'Delete All',
		cancelLabel: 'Cancel',
		severity: 'error',
	})

	if (confirmed) {
		try {
			const response = await axios.delete(generateUrl('/apps/dctistafftimekeepingapp/activities/delete-all'))
			if (response.data && response.data.success) {
				localCourses.value = []
				showSuccessToast('Calendar reset successfully.')
			}
		} catch (error) {
			console.error('Error resetting calendar:', error)
			showErrorToast('Could not reset the calendar.')
		}
	}
}

/**
 * Navigates to the download tab by emitting the goToDownload event with the current month and year.
 */
function navigateToDownload(): void {
	emit('goToDownload', {
		month: currentMonth.value,
		year: currentYear.value,
	})
}

/**
 * Navigates to the upload tab by emitting the goToUpload event.
 */
function navigateToUpload(): void {
	emit('goToUpload')
}
</script>

<template>
	<div :class="$style.calendarContainer">
		<!-- calendar header handles month, year, week navigation, and live hours counters -->
		<CalendarHeader
			:user="props.user"
			:current-month="currentMonth"
			:current-year="currentYear"
			:safe-selected-week-index="safeSelectedWeekIndex"
			:month-options="monthOptions"
			:year-options="yearOptions"
			:week-options="weekOptions"
			:selected-week="selectedWeek"
			:week-worked-hours="hoursSummary.weekWorkedHours"
			:week-normed-hours="hoursSummary.weekNormedHours"
			:month-worked-hours="hoursSummary.monthWorkedHours"
			:month-normed-hours="hoursSummary.monthNormedHours"
			@reset-calendar="resetCalendar"
			@open-add-modal="openGenericAddModal"
			@go-to-download="navigateToDownload"
			@go-to-upload="navigateToUpload"
			@change-month="handleMonthChange"
			@change-year="handleYearChange"
			@change-week="handleWeekChange"
			@shift-week="shiftWeek"
			@go-to-today="goToToday" />

		<!-- calendar grid shows days and activity cards -->
		<CalendarGrid
			:calendar-days="calendarDays"
			:time-slots="timeSlots"
			:get-course-at-slot="getCourseAtSlot"
			@open-add-modal="openAddModal"
			@course-click="onCourseClick"
			@course-delete="deleteCourse"
			@drag-start="onDragStart"
			@drag-end="handleDragEnd"
			@drop="onDrop"
			@resize-start="initResize" />

		<!-- modal for adding or editing an activity -->
		<NewModal
			v-model:activity="newActivity"
			v-model:selected-edit-scope="selectedEditScope"
			:show="showAddModal"
			:editing-course="!!editingCourse"
			:valid-days-for-current-week="validDaysForCurrentWeek"
			:is-saving="isSavingActivity"
			@save="persistActivity"
			@delete="handleDeleteFromModal"
			@close="closeAddModal" />

		<!-- modal for choosing the edit scope (current week or all weeks) -->
		<EditScopeModal
			:show="showEditScopeModal"
			:course-to-delete="!!courseToDelete"
			:is-saving="isSavingActivity"
			@confirm="confirmEditScope"
			@cancel="cancelEditScope" />

		<!-- loading overlay shown during spreadsheet import -->
		<div v-if="isImporting" :class="$style.modalOverlay">
			<div :class="$style.modalContent">
				<h3>Importing Timetable...</h3>
				<p>Generating your calendar, please wait.</p>
			</div>
		</div>
	</div>
</template>

<style module>
/* main container wrapper */
.calendarContainer {
	padding: 24px;
	max-width: 1400px;
	margin: 0 auto;
}

/* fixed overlay background mask */
.modalOverlay {
	position: fixed;
	top: 0;
	bottom: 0;
	inset-inline: 0;
	background: rgba(0, 0, 0, 0.5);
	display: flex;
	justify-content: center;
	align-items: center;
	z-index: 10000;
}

/* modal content wrapper adaptive to Light & Dark theme */
.modalContent {
	background: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
	padding: 24px;
	border-radius: var(--border-radius-large, 8px);
	border: 1px solid var(--color-border, #dcdcdc);
	max-width: 400px;
	width: 100%;
	box-shadow: 0 4px 12px var(--color-box-shadow, rgba(0, 0, 0, 0.2));
	text-align: center;
}
</style>
