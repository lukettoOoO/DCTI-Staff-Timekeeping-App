<script setup lang="ts">
import { ref, onMounted, watch, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { monthNames, timeSlots, activityColors, getActivityTypeLabel } from '../constants/activities'
import { sameEditedActivity, formatHour, isMyCourse } from '../utils/courseUtils'
import { addDays, startOfWeek, formatShortDate, formatLongDate, getWeeksForMonth, getWeekKey, isFixedHoliday, isValidTargetDay, weekKeysOverlap } from '../utils/dateUtils'
import { useCalendarState } from '../composables/useCalendarState'
import CalendarHeader from '../components/TimetableView/CalendarHeader.vue'
import CalendarGrid from '../components/TimetableView/CalendarGrid.vue'
import ActivityModal from '../components/TimetableView/ActivityModal.vue'
import EditScopeModal from '../components/TimetableView/EditScopeModal.vue'
import type { Course } from '../utils/courseUtils'

const emit = defineEmits([
    'coursesImported',
    'goToDownload',
    'goToUpload',
])


function hasOverlapAcrossWeeksWhenApplyingToAll(): boolean {
    const targetDay = newActivity.value.day || (editingCourse.value ? editingCourse.value.day : '')
    if (!targetDay) return false

    const startHour = parseInt(newActivity.value.start_time?.split(':')[0] ?? '0', 10)
    const endHour = parseInt(newActivity.value.end_time?.split(':')[0] ?? '0', 10)

    // Build the set of all weeks where the activity will be applied.
    // When applying to all weeks, we target the academic year
    const now = new Date()
    const baseYear = now.getFullYear()
    const yearsSpan: number[] = []
    if (now.getMonth() >= 8) {
        yearsSpan.push(baseYear, baseYear + 1)
    } else {
        yearsSpan.push(baseYear - 1, baseYear)
    }
    const targetWeeks = new Set<string>()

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

    // Determine what courses to exclude from the overlap check.
    // If editing/moving/resizing an existing activity, we exclude all instances of this activity series.
    const excludeIds = new Set<number | string>()
    let parentActivityId: number | string | undefined = undefined
    let hasParent = false

    if (editingCourse.value) {
        if (editingCourse.value.parent_activity_id !== undefined && editingCourse.value.parent_activity_id !== null) {
            parentActivityId = editingCourse.value.parent_activity_id
            hasParent = true
        }
        if (editingCourse.value.id !== undefined && editingCourse.value.id !== null) {
            excludeIds.add(editingCourse.value.id)
        }
    }

    // We also want to exclude the sibling activities in other weeks if we are editing an existing activity.
    const isSibling = (course: Course): boolean => {
        if (!editingCourse.value) return false
        
        // 1. Match by parent_activity_id
        if (hasParent) {
            return course.parent_activity_id === parentActivityId
        }
        
        // 2. Match by exact ID
        if (course.id !== undefined && course.id !== null && excludeIds.has(course.id)) {
            return true
        }

        // 3. Fallback: match by name, type, staff, location (ignoring time/day because of drag/resize/edit)
        return course.activity === editingCourse.value.activity &&
               course.type === editingCourse.value.type &&
               course.staff === editingCourse.value.staff &&
               course.location === editingCourse.value.location
    }

    // Check if there is an overlap in any of the target weeks.
    for (const course of localCourses.value) {
        // Exclude the activity itself (and its other week instances) from the check
        if (isSibling(course)) {
            continue
        }

        if (course.day !== targetDay) {
            continue
        }

        // Only check weeks where the activity will be applied
        if (!course.week_key || !targetWeeks.has(course.week_key)) {
            continue
        }

        const cStart = parseInt(course.start_time.split(':')[0] ?? '0', 10)
        const cEnd = parseInt(course.end_time.split(':')[0] ?? '0', 10)

        if (startHour < cEnd && endHour > cStart) {
            return true
        }
    }

    return false
}

const props = defineProps({
    courses: {
        type: Array as () => Course[],
        default: () => []
    },
    user: {
        type: String,
        default: ''
    }
})

const {
    currentMonth,
    currentYear,
    currentWeekIndex,
    weekOptions,
    safeSelectedWeekIndex,
    selectedWeek,
    calendarDays,
    validDaysForCurrentWeek,
    monthOptions,
    yearOptions,
    handleMonthChange,
    handleYearChange,
    handleWeekChange,
    shiftWeek
} = useCalendarState()

const isImporting = ref(false)

async function fetchCoursesFromDB() {
    if(!props.user) return

    try {
        const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
        if(response.data && response.data.activities) {
            const activities = response.data.activities
            const universalActivities = activities.filter((c: Course) => !c.week_key)
            
            // Auto-migrate any legacy activities that don't have a week_key into individual weeks
            if (universalActivities.length > 0) {
                isImporting.value = true
                const coursesToBulkSave: Course[] = []
                const yearsSpan: number[] = []
                const now = new Date()
                const baseYear = now.getFullYear()
                if (now.getMonth() >= 8) {
                    yearsSpan.push(baseYear, baseYear + 1)
                } else {
                    yearsSpan.push(baseYear - 1, baseYear)
                }
                for (const ua of universalActivities) {
                    const groupId = Math.floor(Math.random() * 1000000000)
                    for (const year of yearsSpan) {
                        for (let month = 0; month < 12; month++) {
                            const weeksCount = getWeeksForMonth(year, month).length
                            for (let w = 0; w < weeksCount; w++) {
                                if (isValidTargetDay(year, month, w, ua.day)) {
                                    const weekKey = getWeekKey(year, month, w)
                                    coursesToBulkSave.push({ ...ua, id: undefined, week_key: weekKey, parent_activity_id: groupId } as Course)
                                }
                            }
                        }
                    }
                    if (ua.id) {
                        await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${ua.id}`)).catch(() => {})
                    }
                }
                if (coursesToBulkSave.length > 0) {
                    await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
                }
                // Re-fetch to get actual assigned database IDs
                const refreshed = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
                localCourses.value = refreshed.data.activities || []
                isImporting.value = false
            } else {
                localCourses.value = activities
            }
        }
    } catch(error: any) {
        const msg = error.response?.data?.error || error.message || 'Unknown error'
        console.error('Error fetching activities from database:', msg)
        alert("Could not fetch activities from database! Error: " + msg)
    }
}





// create a list only with current logged in user's courses
const myCourses = computed(() => {
    if(!props.user) return []
    return props.courses.filter(course => isMyCourse(course.staff, props.user))
})

// logic for manually added activities
const manualActivities = ref<Course[]>([])
const allMyActivities = computed(() => {
    return [...myCourses.value, ...manualActivities.value] 
})


const showAddModal = ref(false)
const editingCourse = ref<Course | null>(null) // keeping track of the course being edited
const showEditScopeModal = ref(false)
const selectedEditScope = ref<'current' | 'all'>('current')
const isFromDragOrResize = ref(false)
const newActivity = ref<Partial<Course>>({
    activity: '',
    type: 'Curs',
    location: '',
    day: 'Monday',
    start_time: '08:00',
    end_time: '09:00',
    duration_hours: 1
})



// when user clicks on an empty slot in the calendar, open the add activity modal with the day and start time pre-filled based on the clicked slot, and end time defaulting to one hour later, which provides a convenient way for users to quickly add activities directly from the calendar view
function openAddModal(day: string, time: string) {
    const existingCourse = getCourseAtSlot(day, time)
    if(existingCourse) {
        openEditModal(existingCourse)
        return
    }

    selectedEditScope.value = 'current'
    const startHourNum = parseInt(time.split(':')[0] ?? '0', 10)
    const endHourStr = (startHourNum + 1).toString().padStart(2, '0') + ':00'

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

// when clicking on an existing activity, open the modal with the details of that activity for editing
function openEditModal(course: Course) {
    editingCourse.value = course
    selectedEditScope.value = 'current'
    newActivity.value = { ...course }
    showAddModal.value = true
}

function checkOverlap(day: string, startHour: number, endHour: number, excludeCourse: Course | null = null, targetWeekKey?: string): boolean {
    const weekToCheck = targetWeekKey || getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)
    
    for (const c of localCourses.value) {
        if (c.day === day && c !== excludeCourse && (c.week_key === weekToCheck || !c.week_key)) {
            const cStart = parseInt(c.start_time.split(':')[0] ?? '0', 10)
            const cEnd = parseInt(c.end_time.split(':')[0] ?? '0', 10)
            
            if (startHour < cEnd && endHour > cStart) {
                return true
            }
        }
    }
    return false
}

async function persistActivity() {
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
            const shouldOverwrite = window.confirm('Activity may overlap with activities in other weeks. Those activities will be overwritten with this one.')
            if (!shouldOverwrite) {
                return
            }
        }
    }

    isSavingActivity.value = true

    try {
        const currentWeekKey = getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)

        // If creating a NEW activity and applying to ALL weeks
        if (!editingCourse.value && selectedEditScope.value === 'all') {
            const coursesToBulkSave: Course[] = []
            const yearsSpan: number[] = []
            const now = new Date()
            const baseYear = now.getFullYear()
            if (now.getMonth() >= 8) {
                yearsSpan.push(baseYear, baseYear + 1)
            } else {
                yearsSpan.push(baseYear - 1, baseYear)
            }
            const groupId = Math.floor(Math.random() * 1000000000)
            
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
                                parent_activity_id: groupId,
                                edit_scope: 'all'
                            } as Course)
                        }
                    }
                }
            }
            
            await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
            await fetchCoursesFromDB() // Resync fresh IDs
            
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

        const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload)
        
        if (response.data && response.data.success) {
            // Always sync freshly from DB to prevent any visual UI mismatches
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

async function saveManualActivity() {
    await persistActivity()
}

const courseToDelete = ref<Course | null>(null)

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

function deleteCourse(course: Course, event: Event) {
    event.stopPropagation()

    courseToDelete.value = course
    showEditScopeModal.value = true
}

// calendar courses
const localCourses = ref<Course[]>([])

async function initializeCourses() {
    if (!props.user) {
        localCourses.value = []
        return
    }
    
    await fetchCoursesFromDB()

    if(props.courses && props.courses.length > 0) {
        isImporting.value = true
        // Allow UI to render the loading modal before doing heavy synchronous array operations
        await new Promise(resolve => setTimeout(resolve, 50))
        
        const myExcelCourses = props.courses.filter(course => isMyCourse(course.staff, props.user))
        
        let skippedCount = 0
        const coursesToBulkSave: Course[] = []

        const yearsSpan: number[] = []
        const now = new Date()
        const baseYear = now.getFullYear()
        if (now.getMonth() >= 8) {
            yearsSpan.push(baseYear, baseYear + 1)
        } else {
            yearsSpan.push(baseYear - 1, baseYear)
        }

        // Pre-group existing courses by week for O(1) lookup during bulk generation
        const coursesByWeek = new Map<string, Course[]>()
        for (const c of localCourses.value) {
            const key = c.week_key || 'universal'
            if (!coursesByWeek.has(key)) coursesByWeek.set(key, [])
            coursesByWeek.get(key)!.push(c)
        }

        const validWeeksByDay = new Map<string, string[]>()
        const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
        for (const day of daysOfWeek) {
            const weeksForDay: string[] = []
            for (const year of yearsSpan) {
                for (let month = 0; month < 12; month++) {
                    const weeksCount = getWeeksForMonth(year, month).length
                    for (let w = 0; w < weeksCount; w++) {
                        if (isValidTargetDay(year, month, w, day)) {
                            weeksForDay.push(getWeekKey(year, month, w))
                        }
                    }
                }
            }
            validWeeksByDay.set(day, weeksForDay)
        }

        for(const ec of myExcelCourses) {
            const startHour = parseInt(ec.start_time.split(':')[0] ?? '0', 10)
            const endHour = parseInt(ec.end_time.split(':')[0] ?? '0', 10)
            const groupId = Math.floor(Math.random() * 1000000000)

            const targetWeeks = validWeeksByDay.get(ec.day) || []

            for (const weekKey of targetWeeks) {
                const weekCourses = coursesByWeek.get(weekKey) || []

                const isDuplicate = weekCourses.find(c => 
                    c.activity === ec.activity &&
                    c.type === ec.type &&
                    c.location === ec.location &&
                    c.day === ec.day &&
                    c.start_time === ec.start_time &&
                    c.end_time === ec.end_time
                )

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

                    if (hasOverlap) {
                        skippedCount++
                    } else {
                        // Remove inherited ID to avoid updating the same DB entry thousands of times
                        const payload = { ...ec, id: undefined, week_key: weekKey, parent_activity_id: groupId }
                        coursesToBulkSave.push(payload)
                        // Add to local immediately to prevent intra-bulk overlapping
                        localCourses.value.push({ ...payload, id: 'temp-' + Math.random() })
                        weekCourses.push(payload as Course)
                        if (!coursesByWeek.has(weekKey)) coursesByWeek.set(weekKey, weekCourses)
                    }
                }
            }
        }

        if (coursesToBulkSave.length > 0) {
            try {
                const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses: coursesToBulkSave })
                if(resp.data && resp.data.success) {
                    // Refetch from database to secure actual database IDs instead of temporary ones
                    await fetchCoursesFromDB()
                }
            } catch (error: any) {
                const msg = error.response?.data?.error || error.message || 'Unknown error'
                console.error('Error saving courses in bulk:', msg)
                alert('Could not import some courses. Error: ' + msg)
            }
        }

        if (skippedCount > 0) {
            alert(`Some activity occurrences from the Excel file were skipped because they overlap with existing activities in your timetable.`)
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

const currentWeekCoursesMap = computed(() => {
    const currentWeekKey = getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)
    const map = new Map<string, Course>()
    for (const course of localCourses.value) {
        if (course.week_key === currentWeekKey || !course.week_key) {
            map.set(`${course.day}_${course.start_time}`, course)
        }
    }
    return map
})

function getCourseAtSlot(day: string, time: string) {
    return currentWeekCoursesMap.value.get(`${day}_${time}`)
}

function openGenericAddModal() {
    editingCourse.value = null
    selectedEditScope.value = 'current'
    newActivity.value = {
        activity: '',
        type: 'Curs',
        location: '',
        day: validDaysForCurrentWeek.value[0] || 'Monday',
        start_time: '08:00',
        end_time: '09:00',
        duration_hours: 1,
        staff: props.user
    }
    showAddModal.value = true
}

const isSavingActivity = ref(false)

// activity card drag and drop logic
const draggedCourse = ref<Course | null>(null)

function onDragStart(event: DragEvent, course: Course) {
    draggedCourse.value = course
    if(event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move'
    }
}

async function onDrop(event: DragEvent, newDay: string, newTime: string) {
    if(!draggedCourse.value) return

    const course = draggedCourse.value;
    const startHourNum = parseInt(newTime.split(':')[0] || '0', 10)
    const duration = course.duration_hours || 1
    const endHourNum = startHourNum + duration

    if (checkOverlap(newDay, startHourNum, endHourNum, course)) {
        alert('Cannot move here. The activity overlaps with an existing one.')
        draggedCourse.value = null
        return
    }

    // update activity
    course.day = newDay
    course.start_time = newTime
    course.end_time = endHourNum.toString().padStart(2, '0') + ':00'

    editingCourse.value = course
    newActivity.value = { ...course }
    isFromDragOrResize.value = true
    showEditScopeModal.value = true

    draggedCourse.value = null;
}

// activity card resize logic
const isResizing = ref(false)
const resizingCourse = ref<Course | null>(null)
const startY = ref(0)
const initialDuration = ref(0)
const resizeDirection = ref<'top' | 'bottom'>('bottom')
const initialStartTimeHour = ref(0)
const wasResized = ref(false)
const hoveredCell = ref<string | null>(null)

function handleCourseClick(course: Course) {
    if (wasResized.value) {
        wasResized.value = false
        return
    }
    openEditModal(course)
}

function initResize(course: Course, event: MouseEvent, direction: 'top' | 'bottom' = 'bottom') {
    isResizing.value = true
    resizingCourse.value = course
    startY.value = event.clientY
    initialDuration.value = course.duration_hours || 1
    resizeDirection.value = direction
    initialStartTimeHour.value = parseInt(course.start_time.split(':')[0] || '0', 10)

    window.addEventListener('mousemove', onMouseMove)
    window.addEventListener('mouseup', onMouseUp)
}

function onMouseMove(event: MouseEvent) {
    if(!isResizing.value || !resizingCourse.value) return

    wasResized.value = true

    const deltaY = event.clientY - startY.value
    const hoursAdded = Math.round(deltaY / 81)

    if (resizeDirection.value === 'bottom') {
        let newDuration = initialDuration.value + hoursAdded
        if(newDuration < 1) newDuration = 1 
        
        const startH = initialStartTimeHour.value
        const endH = startH + newDuration

        if (!checkOverlap(resizingCourse.value.day, startH, endH, resizingCourse.value)) {
            resizingCourse.value.duration_hours = newDuration
        }

    } else {
        let newDuration = initialDuration.value - hoursAdded
        let newStartHour = initialStartTimeHour.value + hoursAdded
        
        if (newDuration < 1) {
            newDuration = 1
            newStartHour = initialStartTimeHour.value + initialDuration.value - 1
        }
        if (newStartHour < 8) {
            newStartHour = 8
            newDuration = initialDuration.value + (initialStartTimeHour.value - 8)
        }
        
        const endH = newStartHour + newDuration
        
        if (!checkOverlap(resizingCourse.value.day, newStartHour, endH, resizingCourse.value)) {
            resizingCourse.value.duration_hours = newDuration
            resizingCourse.value.start_time = newStartHour.toString().padStart(2, '0') + ':00'
        }
    }
}

async function onMouseUp(event: MouseEvent) {
    if(!resizingCourse.value)
        return

    const course = resizingCourse.value
    isResizing.value = false

    window.removeEventListener('mousemove', onMouseMove)
    window.removeEventListener('mouseup', onMouseUp)

    // set new end time
    const startHourNum = parseInt(course.start_time.split(':')[0] || '0', 10)
    const endHourNum = startHourNum + (course.duration_hours || 1)
    course.end_time = endHourNum.toString().padStart(2, '0') + ':00'

    editingCourse.value = course
    newActivity.value = { ...course }
    isFromDragOrResize.value = true
    showEditScopeModal.value = true
    
    resizingCourse.value = null
    
    // setting a small timeout so the click event that triggers immediately after mouseup can detect that we just finished resizing and prevent the modal from opening
    setTimeout(() => {
        wasResized.value = false
    }, 50)
}

function handleDragEnd() {
    draggedCourse.value = null;
    hoveredCell.value = null;
}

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

function navigateToDownload() {
    emit('goToDownload', { 
        month: currentMonth.value, 
        year: currentYear.value 
    })
}

function navigateToUpload() {
    emit('goToUpload')
}

</script>

<template>
    <div :class="$style.calendarContainer">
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

        <CalendarGrid 
            :calendarDays="calendarDays"
            :timeSlots="timeSlots"
            :getCourseAtSlot="getCourseAtSlot"
            @openAddModal="openAddModal"
            @courseClick="handleCourseClick"
            @courseDelete="deleteCourse"
            @dragStart="onDragStart"
            @dragEnd="handleDragEnd"
            @drop="onDrop"
            @resizeStart="initResize"
        />
        <ActivityModal
            :show="showAddModal"
            :editingCourse="!!editingCourse"
            v-model:activity="newActivity"
            v-model:selectedEditScope="selectedEditScope"
            :validDaysForCurrentWeek="validDaysForCurrentWeek"
            :isSaving="isSavingActivity"
            @save="saveManualActivity"
            @close="showAddModal = false"
        />

        <EditScopeModal
            :show="showEditScopeModal"
            :courseToDelete="!!courseToDelete"
            :isSaving="isSavingActivity"
            @confirm="confirmEditScope"
            @cancel="cancelEditScope"
        />

        <div v-if="isImporting" :class="$style.modalOverlay">
            <div :class="$style.modalContent" style="text-align: center;">
                <h3>Importing Timetable...</h3>
                <p>Generating your calendar, please wait.</p>
            </div>
        </div>
    </div>
</template>

<style module>
.calendarContainer {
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
    max-width: 400px;
    width: 100%;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    text-align: center;
}
</style>