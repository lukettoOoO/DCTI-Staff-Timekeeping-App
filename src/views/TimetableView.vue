<!-- This is the main timetable view, where the user can see and manage their activities in the timekeeping schedule
    This view also interacts with the database, fetching and saving activities. It handles the logic for drag-and-drop
    for the activity cards and has a function to resize the activity cards.
-->
<script setup lang="ts">
import { ref, onMounted, watch, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { timeSlots } from '../constants/activities' // used for the manual add modal
import { isMyCourse } from '../utils/activityUtils' // used to check if an activity belongs to the current user
import { getWeeksForMonth, getWeekKey, isValidTargetDay } from '../utils/dateUtils' // used to get the weeks for a month and to check if a day is valid
import { useCalendarState } from '../composables/useCalendarState' // used to manage the calendar state
import type { Course } from '../utils/activityUtils' // used to define the type of a course
import { useActivityInteraction } from '../composables/useActivityInteraction' // used to handle the drag, drop, and resize logic for activities
import CalendarHeader from '../components/TimetableView/CalendarHeader.vue' // handles the calendar header (month, year, week selector)
import CalendarGrid from '../components/TimetableView/CalendarGrid.vue' // handles the calendar grid
import NewModal from '../components/TimetableView/NewModal.vue' // handles the modal for adding/editing activities
import EditScopeModal from '../components/TimetableView/EditScopeModal.vue' // handles the modal for selecting scope (current or all weeks)
import { showToast } from '../utils/toastUtils.ts'

// events sent to the parent App.vue component
const emit = defineEmits([
    'coursesImported', // sent when activities are successfully imported from the previous step into the calendar and into/from the database
    'goToDownload', // sent when the user clicks the download button
    'goToUpload', // sent when the user clicks the upload button
])

// props received from the parent App.vue component
const props = defineProps({
    courses: {
        type: Array as () => Course[], // array of courses extracted from the timetable
        default: () => [] // default value is an empty array
    },
    user: {
        type: String, // username of the currently logged in user
        default: '' // default value is an empty string
    }
})

// all calendar state variables and functions managed by the useCalendarState composable
const {
    currentMonth, // current selected month in the calendar (0-11)
    currentYear, // current selected year in the calendar
    weekOptions, // array of computed week options for the current month
    safeSelectedWeekIndex, // safe selected week index in the calendar
    selectedWeek, // computed selected week from the week options and selected week index
    calendarDays, // array of calendar days for the current week
    validDaysForCurrentWeek, // array of valid days for the current week
    monthOptions, // array of month options for the current year
    yearOptions, // array of year options for the current month
    handleMonthChange, // handles the month change in the calendar
    handleYearChange, // handles the year change in the calendar
    handleWeekChange, // handles the week change in the calendar
    shiftWeek // shifts the week by one
} = useCalendarState()

// general states
const localCourses = ref<Course[]>([]) // array of all the activities in the calendar and database
const isImporting = ref(false) // state variable used for synchronisation with the database for imports (for blocking the UI when importing the activities from the previous step)
const isSavingActivity = ref(false) // state variable used for synchronisation with the database for saving  (blocking the buttons when saving an activity)

// modal and manual add states
const showAddModal = ref(false) // boolean variable used to show/hide the manual add activity modal
const showEditScopeModal = ref(false) // boolean variable used to show/hide the edit scope modal
const editingCourse = ref<Course | null>(null) // keeping track if a an activity is being edited or not
const selectedEditScope = ref<'current' | 'all'>('current') // selected edit scope
const isFromDragOrResize = ref(false) // boolean variable used to track if the edit/drag/resize operation was initiated from a drag or resize operation
const newActivity = ref<Partial<Course>>({ // 
    activity: '',
    type: 'Curs',
    location: '',
    day: 'Monday',
    start_time: '08:00',
    end_time: '09:00',
    duration_hours: 1
})
const courseToDelete = ref<Course | null>(null) // 

// activity card drag, drop, and resize logic composable
const {
    onDragStart, // called when a drag operation starts
    onDrop, // called when a drop operation ends
    handleDragEnd, // called when a drag operation ends
    handleCourseClick, // called when a activity is clicked
    initResize // called when a resize operation starts
} = useActivityInteraction({
    checkOverlap: (day, startHour, endHour, excludeCourse) => checkOverlap(day, startHour, endHour, excludeCourse), // used to check for overlapping activities, both in the same week and across weeks when applying changes to all weeks
    triggerEditScope: (course) => { // called when an edit operation is triggered for an existing activity
        editingCourse.value = course // setting the course to edit
        newActivity.value = { ...course } // copying the course to edit to the new activity
        isFromDragOrResize.value = true // setting the flag to true to indicate that the edit operation was initiated from a drag or resize operation
        showEditScopeModal.value = true // showing the edit scope modal
    }
})

// calendar activities week mapping helper for the activities in the current selected week in the calendar (to avoid iterating through the whole localCourses array each time)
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

/**
 * Checks if the new activity will overlap with any existing activities when applied to all weeks (previous, current, and next year)
 * @returns boolean - true if there is an overlap, false otherwise
 */
function hasOverlapAcrossWeeksWhenApplyingToAll(): boolean {
    const targetDay = newActivity.value.day || (editingCourse.value ? editingCourse.value.day : '') // gets the target day
    if (!targetDay) {
        return false
    }

    const startHour = parseInt(newActivity.value.start_time?.split(':')[0] ?? '0', 10)
    const endHour = parseInt(newActivity.value.end_time?.split(':')[0] ?? '0', 10)

    // build the set of all weeks where the activity will be applied
    // we apply it to previous, current and next year based on calendar selection
    const baseYear = currentYear.value
    const yearsSpan: number[] = [baseYear - 1, baseYear, baseYear + 1]
    const targetWeeks = new Set<string>()

    // build the span of weeks over which the edits are being applied based on the span of years
    for (const year of yearsSpan) {
        for (let month = 0; month < 12; month++) {
            const weeks = getWeeksForMonth(year, month)
            for (let w = 0; w < weeks.length; w++) {
                if (isValidTargetDay(year, month, w, targetDay)) {
                    targetWeeks.add(getWeekKey(year, month, w))
                }
            }
        }
    }

    // determine what courses to exclude from the overlap check
    // if editing/moving/resizing an existing activity, we exclude all instances of this activity series
    const excludeIds = new Set<number | string>()
    let parentActivityId: number | string | undefined = undefined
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

    // we also want to exclude the sibling activities in other weeks if we are editing an existing activity.
    const isSibling = (course: Course): boolean => {
        // if we're not editing an activity, then no activity can be a sibling
        if (!editingCourse.value) {
            return false
        }
        
        // match by parent_activity_id if there is a parent
        if (hasParent) {
            return course.parent_activity_id === parentActivityId
        }
        
        // match by exact id
        if (course.id !== undefined && course.id !== null && excludeIds.has(course.id)) {
            return true
        }

        // fallback: match by name, type, staff, location (ignoring time/day because of drag/resize/edit)
        return course.activity === editingCourse.value.activity &&
               course.type === editingCourse.value.type &&
               course.staff === editingCourse.value.staff &&
               course.location === editingCourse.value.location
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

        // omit activities from different weeks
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
 * Fetches courses from the database and updates the localCourses ref.
 */
async function fetchCoursesFromDB() {
    if(!props.user) {
        return
    }

    // sends a GET request to the backend to fetch all the activities for the current user
    try {
        const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
        if(response.data && response.data.activities) {
            localCourses.value = response.data.activities
        }
    } catch(error: any) {
        const msg = error.response?.data?.error || error.message || 'Unknown error'
        console.error('Error fetching activities from database:', msg)
        alert("Could not fetch activities from database! Error: " + msg)
    }
}

/**
 * Gets the course at the given day and time slot.
 * @param day - The day of the week (e.g. "Luni", "Marti", "Miercuri", "Joi", "Vineri", "Sambata", "Duminica")
 * @param time - The start time of the activity in HH:MM format (e.g. "08:00", "09:30", "14:00")
 * @returns The course at the given day and time slot, or undefined if there is no course at the given day and time slot
 */
function getCourseAtSlot(day: string, time: string) {
    return currentWeekCoursesMap.value.get(`${day}_${time}`)
}

/**
 * When the user clicks on an empty slot in the calendar, the `openAddModal()` function is called with the day and start time pre-filled based on the clicked slot, and the end time defaulting to one hour later. This provides a convenient way for users to quickly add activities directly from the calendar view.
 * @param day - The day of the week (e.g. "Luni", "Marti", "Miercuri", "Joi", "Vineri", "Sambata", "Duminica")
 * @param time - The start time of the activity in HH:MM format (e.g. "08:00", "09:30", "14:00")
 */
function openAddModal(day: string, time: string) {
    // if there is an existing activity at the selected slot, open the edit modal
    const existingCourse = getCourseAtSlot(day, time)
    if(existingCourse) {
        openEditModal(existingCourse)
        return
    }

    // calculate the times of the selected slot
    selectedEditScope.value = 'current'
    const startHourNum = parseInt(time.split(':')[0] ?? '0', 10)
    const endHourStr = (startHourNum + 1).toString().padStart(2, '0') + ':00'

    // reset with the calculated times for the slot
    newActivity.value = {
        activity: '',
        type: 'Curs',
        location: '',
        day: day,
        start_time: time,
        end_time: endHourStr,
        duration_hours: 1,
        staff: props.user
    }

    showAddModal.value = true
}

/**
 * When clicking on an existing activity, open the modal with the details of that activity for editing.
 * This function also resets the `newActivity` ref with the details of the activity to be edited.
 * @param course - The course to be edited.
 */
function openEditModal(course: Course) {
    editingCourse.value = course // keep track of the activity being edited
    selectedEditScope.value = 'current' // default to current week only
    newActivity.value = { ...course } // reset the newActivity ref with the details of the activity to be edited (create a clone)
    showAddModal.value = true // open the edit modal
}

/**
 * Checks if there is an overlap between the given time slot and any of the existing activities in the current week.
 * @param day - The day of the week (e.g. "Luni", "Marti", "Miercuri", "Joi", "Vineri", "Sambata", "Duminica")
 * @param startHour - The start hour of the time slot (e.g. 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21)
 * @param endHour - The end hour of the time slot (e.g. 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22)
 * @param excludeCourse - The course to exclude from the overlap check (e.g. the currently edited course)
 * @param targetWeekKey - The key of the week to check (default: the current week key)
 * @returns True if there is an overlap, false otherwise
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
 * Persists the new or edited activity to the database by sending a POST request to the backend.
 * @returns True if the activity was persisted successfully, false otherwise
 */
async function persistActivity() {
    // check if the activity is valid
    if(!newActivity.value.activity || !newActivity.value.type || !newActivity.value.start_time || !newActivity.value.end_time) {
        alert('Please fill in the activity name, type, and time.')
        return
    }

    const startHour = parseInt(newActivity.value.start_time.split(':')[0] ?? '0', 10)
    const endHour = parseInt(newActivity.value.end_time.split(':')[0] ?? '0', 10)

    if (startHour >= endHour) {
        alert('The end time must be after the start time.')
        return
    }

    if (selectedEditScope.value === 'current') {
        if (checkOverlap(newActivity.value.day!, startHour, endHour, editingCourse.value)) {
            alert('This activity overlaps with an existing one on the selected day.')
            return
        }
    } else if (selectedEditScope.value === 'all') {
        if (hasOverlapAcrossWeeksWhenApplyingToAll()) {
            // window.confirm returns true or false whether the user confirmed or not
            const shouldOverwrite = window.confirm('Activity may overlap with activities in other weeks. Those activities will be overwritten with this one.')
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

        // if creating a NEW activity and applying to ALL weeks
        if (!editingCourse.value && selectedEditScope.value === 'all') {
            const coursesToBulkSave: Course[] = []
            const baseYear = currentYear.value
            const yearsSpan: number[] = [baseYear - 1, baseYear, baseYear + 1]
            // all recurring activities have the same parent activity id
            const parentActivityId = Math.floor(Math.random() * 1000000000)
            
            // build the list based on the recurring activity in the span of this year, previous year and next year based on the current year
            for (const year of yearsSpan) {
                for (let month = 0; month < 12; month++) {
                    const weeksCount = getWeeksForMonth(year, month).length
                    for (let w = 0; w < weeksCount; w++) {
                        if (isValidTargetDay(year, month, w, newActivity.value.day!)) {
                            const weekKey = getWeekKey(year, month, w)
                            coursesToBulkSave.push({ 
                                ...newActivity.value, 
                                id: undefined, 
                                week_key: weekKey, 
                                parent_activity_id: parentActivityId,
                                edit_scope: 'all'
                            } as Course)
                        }
                    }
                }
            }
            
            // save in bulk (or update)
            await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
            await fetchCoursesFromDB() // resync fresh IDs
            
            showAddModal.value = false
            showEditScopeModal.value = false
            editingCourse.value = null
            return
        }
        
        const payload = {
            ...newActivity.value,
            week_key: currentWeekKey,
            edit_scope: selectedEditScope.value,
        }

        // save single activity (or update)
        const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload)
        
        if (response.data && response.data.success) {
            // always sync freshly from database to prevent any visual UI mismatches
            await fetchCoursesFromDB()
        }

        showAddModal.value = false
        showEditScopeModal.value = false
        editingCourse.value = null
        isFromDragOrResize.value = false
    } catch (error: any) {
        const msg = error.response?.data?.error || error.message || 'Unknown error'
        alert('Could not save the activity in the database. Error: ' + msg)
        console.error(error)
    } finally {
        isSavingActivity.value = false
    }
}

/**
 * Updates the current edit scope and either calls executeDelete() (if a course is deleted) or persistActivity() (if an activity is being added/edited)
 * @param scope - The scope of the edit operation
 */
async function confirmEditScope(scope: 'current' | 'all') {
    selectedEditScope.value = scope
    if (courseToDelete.value) {
        await executeDelete(scope)
    } else {
        await persistActivity()
    }
}

async function executeDelete(scope: 'current' | 'all') {
    isSavingActivity.value = true
    try {
        const course = courseToDelete.value!
        if(course.id !== undefined && course.id !== null && !String(course.id).startsWith('temp-')) {
            // if course is from the db, delete also from backend
            await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${course.id}&scope=${scope}`))
        }

        // Just fetch courses to refresh the grid properly and cleanly sync with backend state
        await fetchCoursesFromDB()

        showEditScopeModal.value = false
        courseToDelete.value = null
    } catch (error: any) {
        const msg = error.response?.data?.error || error.message || 'Unknown error'
        console.error('Error deleting course:', msg)
        alert("Could not delete the activity from Database! Error: " + msg)
    } finally {
        isSavingActivity.value = false
    }
}

/**
 * Closes the edit scope modal, resetting the values of the course that was to be deleted or added/edited.
 */
function cancelEditScope() {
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
 * Deletes the given course and shows a confirm message that this activity will be deleted from the database if the user confirms the action
 * @param course - The course to delete
 * @param event - The event that triggered the deletion (used to prevent the event from propagating to other elements)
 */
function deleteCourse(course: Course, event: Event) {
    // stop propagation to prevent rendering of the edit modal
    event.stopPropagation()

    courseToDelete.value = course
    showEditScopeModal.value = true
}

/**
 * Initializes the activities by fetching them from the database and preparing them for display in the calendar.
 * Also handles the initial import of activities from an Excel sheet.
 * @returns {Promise<void>}
 */
async function initializeCourses() {
    if (!props.user) {
        localCourses.value = []
        return
    }
    
    await fetchCoursesFromDB()

    // activities from parent component for initial import of courses from excel sheet
    if(props.courses && props.courses.length > 0) {
        isImporting.value = true
        // allow UI to render the loading modal before doing heavy synchronous array operations
        await new Promise(resolve => setTimeout(resolve, 50))
        
        const myExcelCourses = props.courses.filter(course => isMyCourse(course.staff, props.user))
        
        let skippedCount = 0
        const coursesToBulkSave: Course[] = []

        const baseYear = currentYear.value
        const yearsSpan: number[] = [baseYear - 1, baseYear, baseYear + 1]

        // pre-group existing courses by week for O(1) lookup during bulk generation
        const coursesByWeek = new Map<string, Course[]>()
        for (const c of localCourses.value) {
            const key = c.week_key!
            if (!coursesByWeek.has(key)) coursesByWeek.set(key, []) // this is a check to see if the key already exists in the map; if it does not, it will create a new entry in the map with the given key and an empty array as the value; if it does exist, it will do nothing
            coursesByWeek.get(key)!.push(c) // this pushes the current course into the array associated with the given key
        }

        // this is a map where the keys are the days of the week and the values are the week keys for that day
        const validWeeksByDay = new Map<string, string[]>()
        const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'] // this is an array of the days of the week
        for (const day of daysOfWeek) { // this loops through the days of the week
            const weeksForDay: string[] = [] // this is an array of the week keys for that day
            for (const year of yearsSpan) { // this is an array of the years to check
                for (let month = 0; month < 12; month++) { // this loops through the months of the year
                    const weeksCount = getWeeksForMonth(year, month).length // this gets the number of weeks in the current month
                    for (let w = 0; w < weeksCount; w++) { // this loops through the weeks of the current month
                        if (isValidTargetDay(year, month, w, day)) { // this checks if the current week is a valid target day
                            weeksForDay.push(getWeekKey(year, month, w)) // this pushes the current week key into the weeksForDay array
                        }
                    }
                }
            }
            validWeeksByDay.set(day, weeksForDay) // this sets the current day as a key in the validWeeksByDay map with the value of weeksForDay
        }

        for(const ec of myExcelCourses) {
            const startHour = parseInt(ec.start_time.split(':')[0] ?? '0', 10) // this parses the start time of the course and converts it to an integer
            const endHour = parseInt(ec.end_time.split(':')[0] ?? '0', 10) // this parses the end time of the course and converts it to an integer
            const parentActivityId = Math.floor(Math.random() * 1000000000) // this generates a random group ID for the course

            const targetWeeks = validWeeksByDay.get(ec.day) || [] // this gets the week keys for the current day

            // this loops through all the valid weeks for the current day, checking for duplicate courses and overlaps, creating the courses if no overlaps are found
            for (const weekKey of targetWeeks) {
                const weekCourses = coursesByWeek.get(weekKey) || []

                // verify duplicates
                const isDuplicate = weekCourses.find(c => 
                    c.activity === ec.activity &&
                    c.type === ec.type &&
                    c.location === ec.location &&
                    c.day === ec.day &&
                    c.start_time === ec.start_time &&
                    c.end_time === ec.end_time
                )

                // verify overlaps
                if(!isDuplicate) {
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
                        // remove inherited ID to avoid updating the same DB entry thousands of times
                        const payload = { ...ec, id: undefined, week_key: weekKey, parent_activity_id: parentActivityId }
                        coursesToBulkSave.push(payload) // this adds the payload to the coursesToBulkSave array
                        // add to local immediately to prevent intra-bulk overlapping
                        localCourses.value.push({ ...payload, id: 'temp-' + Math.random() }) // this adds the payload to the localCourses array with a temporary ID
                        weekCourses.push(payload as Course) // this adds the payload to the weekCourses array
                        if (!coursesByWeek.has(weekKey)) {
                            coursesByWeek.set(weekKey, weekCourses) // this sets the current week key as a key in the coursesByWeek map with the value of weekCourses
                        }
                    }
                }
            }
        }

        // save activities
        if (coursesToBulkSave.length > 0) {
            try {
                const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
                if(resp.data && resp.data.success) {
                    // refetch from database to secure actual database IDs instead of temporary ones
                    await fetchCoursesFromDB()
                }
            } catch (error: any) {
                const msg = error.response?.data?.error || error.message || 'Unknown error'
                console.error('Error saving courses in bulk:', msg)
                alert('Could not import some courses. Error: ' + msg)
            }
        }

        if (skippedCount > 0) {
            showToast(`Some activity occurrences from the Excel file were skipped because they overlap with existing activities in your timetable.`)
        }

        isImporting.value = false
        emit('coursesImported')
    }
}

// when page is loaded, initialize the calendar with the courses of the logged in user
onMounted(() => {
    initializeCourses()
})

// if user changes (logs out and another logs in), courses are being updated
watch(() => props.user, () => {
    initializeCourses()
})

/**
 * Opens the add activity modal with the given day and start time pre-filled based on the clicked slot, and the end time defaulting to one hour later. This provides a convenient way for users to quickly add activities directly from the calendar view.
 */
function openGenericAddModal() {
    editingCourse.value = null // to let the template know we are not in editing mode
    selectedEditScope.value = 'current' // default to current week
    newActivity.value = { // default values for input fields
        activity: '',
        type: 'Curs',
        location: '',
        day: validDaysForCurrentWeek.value[0] || 'Monday',
        start_time: '08:00',
        end_time: '09:00',
        duration_hours: 1,
        staff: props.user
    }
    showAddModal.value = true // show the modal
}

/**
 * Handles the click event on a course in the calendar grid.
 * Calls the shared `handleCourseClick` function with `openEditModal` as the callback.
 * @param course Course - The course that was clicked on.
 */
function onCourseClick(course: Course) {
    handleCourseClick(course, openEditModal) // open edit modal
}

/**
 * Resets the calendar by deleting all activities from the database.
 * It first prompts the user for confirmation and then sends a DELETE request to the server to remove all activities.
 * If the deletion is successful, it updates the localCourses ref.
 * @returns Promise<void>
 */
async function resetCalendar() {
    if (confirm("Are you sure?\n\nThis will permanently delete all activities from your personal calendar.")) {
        try {
            const response = await axios.delete(generateUrl('/apps/dctistafftimekeepingapp/activities/delete-all'))
            if (response.data && response.data.success) {
                localCourses.value = []
            }
        } catch (error) {
            console.error('Error resetting calendar:', error)
            alert("Could not reset the calendar!")
        }
    }
}

/**
 * Navigates to the download tab by emitting the goToDownload event with the current month and year.
 * @returns void
 */
function navigateToDownload() {
    emit('goToDownload', { 
        month: currentMonth.value, 
        year: currentYear.value 
    })
}

/**
 * Navigates to the upload tab by emitting the goToUpload event.
 * @returns void
 */
function navigateToUpload() {
    emit('goToUpload')
}
</script>

<template>
    <div :class="$style.calendarContainer">
        <!-- calendar header handles month, year, and week navigation -->
        <CalendarHeader 
            :user="props.user"
            :currentMonth="currentMonth"
            :currentYear="currentYear"
            :safeSelectedWeekIndex="safeSelectedWeekIndex"
            :monthOptions="monthOptions"
            :yearOptions="yearOptions"
            :weekOptions="weekOptions"
            :selectedWeek="selectedWeek"
            @resetCalendar="resetCalendar"
            @openAddModal="openGenericAddModal"
            @goToDownload="navigateToDownload"
            @goToUpload="navigateToUpload"
            @changeMonth="handleMonthChange"
            @changeYear="handleYearChange"
            @changeWeek="handleWeekChange"
            @shiftWeek="shiftWeek"
        />

        <!-- calendar grid shows days and activity cards -->
        <CalendarGrid 
            :calendarDays="calendarDays"
            :timeSlots="timeSlots"
            :getCourseAtSlot="getCourseAtSlot"
            @openAddModal="openAddModal"
            @courseClick="onCourseClick"
            @courseDelete="deleteCourse"
            @dragStart="onDragStart"
            @dragEnd="handleDragEnd"
            @drop="onDrop"
            @resizeStart="initResize"
        />
        
        <!-- modal for adding or editing an activity -->
        <NewModal
            :show="showAddModal"
            :editingCourse="!!editingCourse"
            v-model:activity="newActivity"
            v-model:selectedEditScope="selectedEditScope"
            :validDaysForCurrentWeek="validDaysForCurrentWeek"
            :isSaving="isSavingActivity"
            @save="persistActivity"
            @close="showAddModal = false"
        />

        <!-- modal for choosing the edit scope (current week or all weeks) -->
        <EditScopeModal
            :show="showEditScopeModal"
            :courseToDelete="!!courseToDelete"
            :isSaving="isSavingActivity"
            @confirm="confirmEditScope"
            @cancel="cancelEditScope"
        />

        <!-- loading overlay shown during spreadsheet import -->
        <div v-if="isImporting" :class="$style.modalOverlay">
            <div :class="$style.modalContent" style="text-align: center;">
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
    top: 0; left: 0; right: 0; bottom: 0;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 10000;
}

/* modal content wrapper */
.modalContent {
    background: var(--color-main-background, #fff);
    padding: 24px;
    border-radius: var(--border-radius-large, 8px);
    max-width: 400px;
    width: 100%;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    text-align: center;
}
</style>
