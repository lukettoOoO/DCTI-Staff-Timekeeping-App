<script setup lang="ts">
import { ref, onMounted, watch, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const emit = defineEmits([
    'coursesImported',
    'goToDownload',
    'goToUpload',
])

	interface Course {
        id?: number | string
		activity: string
		staff: string
		location: string
		type: string
		day: string
		start_time: string
		end_time: string
		duration_hours: number
		week_key?: string
        parent_activity_id?: number
	}

function sameEditedActivity(left: Course, right: Course): boolean {
    if (left.parent_activity_id !== undefined && left.parent_activity_id !== null) {
        return left.parent_activity_id === right.parent_activity_id
    }

    return left.activity === right.activity
        && left.type === right.type
        && left.location === right.location
        && left.staff === right.staff
        && left.day === right.day
        && left.start_time === right.start_time
        && left.end_time === right.end_time
        && left.duration_hours === right.duration_hours
}

function weekKeysOverlap(leftWeekKey?: string, rightWeekKey?: string): boolean {
    if (!leftWeekKey || !rightWeekKey) {
        return true
    }

    return leftWeekKey === rightWeekKey
}

function hasOverlapAcrossWeeksWhenApplyingToAll(): boolean {
    const targetDay = newActivity.value.day || (editingCourse.value ? editingCourse.value.day : '')
    if (!targetDay) return false

    const startHour = parseInt(newActivity.value.start_time?.split(':')[0] ?? '0', 10)
    const endHour = parseInt(newActivity.value.end_time?.split(':')[0] ?? '0', 10)

    // Build the set of all weeks where the activity will be applied.
    // When applying to all weeks, we target the 3-year span (baseYear-1 to baseYear+1).
    const baseYear = new Date().getFullYear()
    const yearsSpan = [baseYear - 1, baseYear, baseYear + 1]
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

const currentMonth = ref(new Date().getMonth())
const currentYear = ref(new Date().getFullYear())
const currentWeekIndex = ref(0)

const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
]

const monthShortNames = [
    'jan.', 'feb.', 'mar.', 'apr.', 'may', 'jun.',
    'jul.', 'aug.', 'sep.', 'oct.', 'nov.', 'dec.'
]

const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
const timeSlots = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', 
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', 
    '20:00', '21:00'
]

function addDays(date: Date, days: number) {
    const nextDate = new Date(date)
    nextDate.setDate(nextDate.getDate() + days)
    return nextDate
}

function startOfWeek(date: Date) {
    const weekStart = new Date(date)
    const dayIndex = weekStart.getDay()
    const offset = dayIndex === 0 ? -6 : 1 - dayIndex
    weekStart.setDate(weekStart.getDate() + offset)
    weekStart.setHours(0, 0, 0, 0)
    return weekStart
}

function formatShortDate(date: Date) {
    return `${date.getDate()} ${monthShortNames[date.getMonth()] ?? ''}`.trim()
}

function formatLongDate(date: Date) {
    return `${date.getDate()} ${monthNames[date.getMonth()] ?? ''} ${date.getFullYear()}`.trim()
}

function getWeeksForMonth(year: number, month: number) {
    const normalizedYear = Number.isFinite(year) ? year : new Date().getFullYear()
    const normalizedMonth = Math.min(11, Math.max(0, month))
    const firstDayOfMonth = new Date(normalizedYear, normalizedMonth, 1)
    const lastDayOfMonth = new Date(normalizedYear, normalizedMonth + 1, 0)
    const weeks = []

    let currentStart = startOfWeek(firstDayOfMonth)
    while (currentStart <= lastDayOfMonth) {
        const currentEnd = addDays(currentStart, 6)
        weeks.push({
            start: currentStart,
            end: currentEnd,
            label: `${formatShortDate(currentStart)} - ${formatShortDate(currentEnd)}`
        })
        currentStart = addDays(currentStart, 7)
    }

    return weeks
}

function getWeekKey(year: number, month: number, weekIndex: number): string {
    const weeks = getWeeksForMonth(year, month)
    if (weekIndex < 0 || weekIndex >= weeks.length) {
        return ''
    }
    const week = weeks[weekIndex]
    return `${year}-${month + 1}-${weekIndex}`
}

function isFixedHoliday(date: Date): boolean {
    const month = date.getMonth() + 1
    const day = date.getDate()
    const fixedHolidays = [
        '1-1', '1-2', '1-6', '1-7', '1-24', '5-1', '6-1', 
        '8-15', '11-30', '12-1', '12-25', '12-26'
    ]
    return fixedHolidays.includes(`${month}-${day}`)
}

function isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string): boolean {
    const weeks = getWeeksForMonth(year, month)
    const week = weeks[weekIndex]
    if (!week) return false
    const dayIndex = daysOfWeek.indexOf(dayName)
    const date = addDays(week.start, dayIndex)
    return date.getMonth() === month && !isFixedHoliday(date)
}

const weekOptions = computed(() => getWeeksForMonth(currentYear.value, currentMonth.value))

const safeSelectedWeekIndex = computed(() => {
    if (weekOptions.value.length === 0) {
        return 0
    }

    return Math.min(Math.max(currentWeekIndex.value, 0), weekOptions.value.length - 1)
})

const selectedWeek = computed(() => weekOptions.value[safeSelectedWeekIndex.value] ?? null)

const calendarDays = computed(() => {
    if (!selectedWeek.value) {
        return daysOfWeek.map((dayName) => ({
            key: dayName,
            name: dayName,
            dateLabel: '',
            fullDateLabel: '',
            isCurrentMonth: true,
            isHoliday: false,
            isValid: true
        }))
    }

    return daysOfWeek.map((dayName, index) => {
        const date = addDays(selectedWeek.value!.start, index)
        const isCurrent = date.getMonth() === currentMonth.value
        const isHoliday = isFixedHoliday(date)

        return {
            key: dayName,
            name: dayName,
            dateLabel: formatShortDate(date),
            fullDateLabel: formatLongDate(date),
            isCurrentMonth: isCurrent,
            isHoliday: isHoliday,
            isValid: isCurrent && !isHoliday
        }
    })
})

const validDaysForCurrentWeek = computed(() => {
    return calendarDays.value.filter(d => d.isValid).map(d => d.key)
})

const monthOptions = computed(() => monthNames.map((label, index) => ({ label, value: index })))

const yearOptions = computed(() => {
    const currentYearNum = new Date().getFullYear()
    const baseYear = currentYear.value || currentYearNum
    const years = new Set<number>()

    for (let year = baseYear - 2; year <= baseYear + 2; year++) {
        years.add(year)
    }

    years.add(currentYearNum)
    years.add(currentYear.value)

    return Array.from(years).sort((left, right) => left - right)
})

function handleMonthChange(event: Event) {
    const target = event.target as HTMLSelectElement | null
    const nextMonth = Number.parseInt(target?.value ?? '', 10)

    if (!Number.isNaN(nextMonth)) {
        currentMonth.value = nextMonth
        currentWeekIndex.value = 0
    }
}

function handleYearChange(event: Event) {
    const target = event.target as HTMLSelectElement | null
    const nextYear = Number.parseInt(target?.value ?? '', 10)

    if (!Number.isNaN(nextYear)) {
        currentYear.value = nextYear
        currentWeekIndex.value = 0
    }
}

function handleWeekChange(event: Event) {
    const target = event.target as HTMLSelectElement | null
    const nextWeekIndex = Number.parseInt(target?.value ?? '', 10)

    if (!Number.isNaN(nextWeekIndex)) {
        currentWeekIndex.value = nextWeekIndex
    }
}

function shiftWeek(direction: number) {
    if (weekOptions.value.length === 0) {
        return
    }

    const nextIndex = Math.min(
        Math.max(safeSelectedWeekIndex.value + direction, 0),
        weekOptions.value.length - 1
    )

    if (nextIndex !== safeSelectedWeekIndex.value) {
        currentWeekIndex.value = nextIndex
    }
}

watch(weekOptions, (weeks) => {
    if (weeks.length === 0) {
        return
    }

    if (currentWeekIndex.value > weeks.length - 1) {
        currentWeekIndex.value = weeks.length - 1
    }
})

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
                const baseYear = new Date().getFullYear()
                for (let y = baseYear - 1; y <= baseYear + 1; y++) {
                    yearsSpan.push(y)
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

function formatHour(timeString?: string) {
    if(!timeString) 
        return '';
    return timeString.split(':')[0];
}

function normalizeText(text: string) {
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

const activityColors: Record<string, { bg: string, border: string }> = {
    'Curs': { bg: '#0082c922', border: '#0082c9' },
    'Seminar': { bg: '#46ba6122', border: '#46ba61' },
    'Laborator': { bg: '#e2863b22', border: '#e2863b' },
    'Proiect': { bg: '#9b59b622', border: '#9b59b6' },
    'Îndrumare doctoranzi': { bg: '#f1c40f22', border: '#f1c40f' },
    'Consultații': { bg: '#f39c1222', border: '#f39c12' },
    'Evaluare': { bg: '#f1c40f22', border: '#f1c40f' },
    'Pregătire pentru activitatea didactică': { bg: '#f39c1222', border: '#f39c12' },
    'Documentare pentru cercetare': { bg: '#1abc9c22', border: '#1abc9c' },
    'Documentare oportunități de finanțare proiecte': { bg: '#16a08522', border: '#16a085' },
    'Elaborare de cercetare': { bg: '#1abc9c22', border: '#1abc9c' },
    'Proiecte de cercetare': { bg: '#16a08522', border: '#16a085' },
    'Implicare neremunerată în problematica societății': { bg: '#e91e6322', border: '#e91e63' },
    'Gestiune cooperări internaționale': { bg: '#c2185b22', border: '#c2185b' },
    'Alte activități': { bg: '#e91e6322', border: '#e91e63' },
    'cap. A II': { bg: '#f1c40f22', border: '#f1c40f' },
    'cap. B': { bg: '#1abc9c22', border: '#1abc9c' },
    'cap. C': { bg: '#e91e6322', border: '#e91e63' },
    'Deplasare internă': { bg: '#7f8c8d22', border: '#7f8c8d' },
    'Deplasare externă': { bg: '#34495e22', border: '#34495e' },
    'Nu se aplică': { bg: '#55555522', border: '#555555' },
    'Concediu de odihnă': { bg: '#8bc34a22', border: '#8bc34a' },
    'Concediu medical': { bg: '#e9322d22', border: '#e9322d' },
    'Concediu fără salariu': { bg: '#9e9e9e22', border: '#9e9e9e' },
    'Concediu creștere copil': { bg: '#00bcd422', border: '#00bcd4' },
    'Concediu de maternitate': { bg: '#ff980022', border: '#ff9800' },
    'Absențe nemotivate': { bg: '#b71c1c22', border: '#b71c1c' }
}

// function to calculate the height of an activity card based on its duration in hours
function getCardStyle(course: Course) {
    const duration = course.duration_hours || 1 // default to 1 hour if duration is not provided

    const colors = activityColors[course.type] || { bg: '#55555522', border: '#555555' }

    return {
        position: 'absolute' as const,
        top: '0',
        left: '0',
        right: '0',
        // if activity is one hour, then 100%, if it is two hours, then 200% + 1px for the border between cells
        height: `calc(${duration * 100}% + ${duration - 1}px)`,
        zIndex: 10,
        boxSizing: 'border-box' as const,
        backgroundColor: colors.bg,
        borderLeft: `4px solid ${colors.border}`,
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

const availableHours = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', 
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', 
    '20:00', '21:00', '22:00'
]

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
const activityTypeGroups = [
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

const activityTypeLabels: Record<string, string> = {
    'Curs': 'Curs',
    'Seminar': 'Seminar',
    'Laborator': 'Laborator',
    'Proiect': 'Proiect',
    'Îndrumare doctoranzi': 'Îndrumare doctoranzi',
    'Consultații': 'Consultații',
    'Evaluare': 'Evaluare',
    'Pregătire pentru activitatea didactică': 'Pregătire activ. didactică',
    'Documentare pentru cercetare': 'Documentare pentru cercetare',
    'Documentare oportunități de finanțare proiecte': 'Documentare oportunități finanțare',
    'Elaborare de cercetare': 'Elaborare de cercetare',
    'Proiecte de cercetare': 'Proiecte de cercetare',
    'Implicare neremunerată în problematica societății': 'Implicare în problematica societății',
    'Gestiune cooperări internaționale': 'Gestiune cooperări internaționale',
    'Alte activități': 'Alte activități',
    'cap. A II': 'Cap. A II',
    'cap. B': 'Cap. B',
    'cap. C': 'Cap. C',
    'Deplasare internă': 'Deplasare internă',
    'Deplasare externă': 'Deplasare externă',
    'Nu se aplică': 'Nu se aplică',
    'Concediu de odihnă': 'Concediu de odihnă',
    'Concediu medical': 'Concediu medical',
    'Concediu fără salariu': 'Concediu fără salariu',
    'Concediu creștere copil': 'Concediu creștere copil',
    'Concediu de maternitate': 'Concediu de maternitate',
    'Absențe nemotivate': 'Absențe nemotivate',
}

function getActivityTypeLabel(type: string) {
    return activityTypeLabels[type] ?? type
}

function calculateDuration(start?: string, end?: string): number {
    if(!start || !end) return 0
    const startHour = parseInt(start.split(':')[0] ?? '0', 10)
    const endHour = parseInt(end.split(':')[0] ?? '0', 10)
    return Math.max(0, endHour - startHour)
}

// when start time or end time is changed in the add/edit modal, automatically update the duration of the activity, and ensure that end time is always after start time
function updateModalDuration() {
    let startH = parseInt(newActivity.value.start_time?.split(':')[0] ?? '0', 10)
    let endH = parseInt(newActivity.value.end_time?.split(':')[0] ?? '0', 10)
    
    if (startH >= endH) {
        endH = startH + 1
        newActivity.value.end_time = endH.toString().padStart(2, '0') + ':00'
    }
    
    newActivity.value.duration_hours = endH - startH
}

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

    try {
        const currentWeekKey = getWeekKey(currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)

        // If creating a NEW activity and applying to ALL weeks
        if (!editingCourse.value && selectedEditScope.value === 'all') {
            const coursesToBulkSave: Course[] = []
            const yearsSpan: number[] = []
            const baseYear = new Date().getFullYear()
            for (let y = baseYear - 1; y <= baseYear + 1; y++) {
                yearsSpan.push(y)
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
        const myExcelCourses = props.courses.filter(course => isMyCourse(course.staff, props.user))
        
        let skippedCount = 0
        const coursesToBulkSave: Course[] = []

        // Generate the 3-year span to inject the schedule into (from 1 year ago to 1 year in the future)
        const yearsSpan: number[] = []
        const baseYear = new Date().getFullYear()
        for (let y = baseYear - 1; y <= baseYear + 1; y++) {
            yearsSpan.push(y)
        }

        // Pre-group existing courses by week for O(1) lookup during bulk generation
        const coursesByWeek = new Map<string, Course[]>()
        for (const c of localCourses.value) {
            const key = c.week_key || 'universal'
            if (!coursesByWeek.has(key)) coursesByWeek.set(key, [])
            coursesByWeek.get(key)!.push(c)
        }

        for(const ec of myExcelCourses) {
            const startHour = parseInt(ec.start_time.split(':')[0] ?? '0', 10)
            const endHour = parseInt(ec.end_time.split(':')[0] ?? '0', 10)
            const groupId = Math.floor(Math.random() * 1000000000)

            for (const year of yearsSpan) {
                for (let month = 0; month < 12; month++) {
                    const weeksCount = getWeeksForMonth(year, month).length
                    for (let w = 0; w < weeksCount; w++) {
                        if (!isValidTargetDay(year, month, w, ec.day)) {
                            continue
                        }
                        const weekKey = getWeekKey(year, month, w)
                        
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
        <div :class="$style.header">
            <div>
                <h2>Personal Timetable View</h2>
                <p>User: <strong>{{ props.user }}</strong></p>
                <p style="color: #888; font-size: 13px; max-width: 600px; margin-top: 4px;">
                    ⓘ <strong>Info:</strong> This is your permanently saved calendar.
                    Drag and drop the cards to move them, or drag the edges to resize them.
                    Click on the cards to edit them.
                    Click on any available slots to add new activities or use the "Add Activity" button.
                </p>
            </div>
            
            <div :class="$style.headerActions">
                <button class="button error" @click="resetCalendar" style="font-weight: bold;">
                     Reset
                </button>
                <button class="button" @click="openGenericAddModal" :class="$style.mainAddButton">
                    &plus; Add Activity
                </button>  
                <button class="button primary" @click="navigateToDownload" style="font-weight: bold;">
                    Next: Generate Documents &rarr;
                </button>
                <button class="button secondary" @click="navigateToUpload" style="font-weight: bold;">
                    &larr; Back: Upload Timetable
                </button>              
            </div>
        </div>

        <div :class="$style.periodBar">
            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Month</label>
                <select :class="$style.periodSelect" :value="currentMonth" @change="handleMonthChange">
                    <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>

            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Year</label>
                <select :class="$style.periodSelect" :value="currentYear" @change="handleYearChange">
                    <option v-for="year in yearOptions" :key="year" :value="year">
                        {{ year }}
                    </option>
                </select>
            </div>

            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Week</label>
                <select :class="$style.periodSelect" :value="safeSelectedWeekIndex" @change="handleWeekChange">
                    <option v-for="(week, index) in weekOptions" :key="week.label + index" :value="index">
                        Week {{ index + 1 }}: {{ week.label }}
                    </option>
                </select>
            </div>

            <div :class="$style.weekNavigation">
                <button
                    class="button"
                    :class="$style.weekNavButton"
                    type="button"
                    :disabled="safeSelectedWeekIndex === 0"
                    @click="shiftWeek(-1)"
                >
                    &larr; Prev week
                </button>
                <button
                    class="button"
                    :class="$style.weekNavButton"
                    type="button"
                    :disabled="safeSelectedWeekIndex >= weekOptions.length - 1"
                    @click="shiftWeek(1)"
                >
                    Next week &rarr;
                </button>
            </div>

            <div :class="$style.periodSummary">
                <strong>{{ monthNames[currentMonth] }} {{ currentYear }}</strong>
                <span v-if="selectedWeek">Week {{ safeSelectedWeekIndex + 1 }}: {{ selectedWeek.label }}</span>
            </div>
        </div>

        <div :class="$style.gridWrapper">
            <table :class="$style.calendarTable">
                <thead>
                    <tr>
                        <th :class="$style.timeColumn">Hour \ Day</th>
                        <th v-for="day in calendarDays" :key="day.key" :class="$style.dayColumn">
                            <div>{{ day.name }}</div>
                            <div :class="$style.dayDate">
                                {{ day.dateLabel }}
                                <span v-if="day.isHoliday" style="color: var(--color-error, #e9322d); font-size: 10px; display: block;">(Holiday)</span>
                            </div>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="time in timeSlots" :key="time">
                        <td :class="$style.timeLabel">{{ time }}</td>
                        <!-- for each day at current time slot, display a cell-->
                        <td 
                            v-for="day in calendarDays" 
                            :key="day.key" 
                            :class="[$style.calendarCell, hoveredCell === day.key + time && day.isValid ? $style.calendarCellHovered : '', !day.isValid ? $style.disabledCell : '']"
                            @click="day.isValid ? openAddModal(day.key, time) : null"
                            @mouseenter="day.isValid ? (hoveredCell = day.key + time) : null"
                            @mouseleave="hoveredCell = null"
                            @dragenter.prevent="day.isValid ? (hoveredCell = day.key + time) : null"
                            @dragover.prevent
                            @drop="day.isValid ? onDrop($event, day.key, time) : null; hoveredCell = null"
                        >
                            
                            <!-- if there is an activity at this time slot, display it -->
                             <template v-for="course in [getCourseAtSlot(day.key, time)]" :key="day.key + time + 'wrapper'">
                                 <div 
                                    v-if="course && day.isValid" 
                                    :class="$style.courseCard"
                                    :style="getCardStyle(course)"
                                    draggable="true"
                                    @mouseenter="hoveredCell = day.key + time"
                                    @dragstart="onDragStart($event, course); hoveredCell = null"
                                    @dragend="handleDragEnd"
                                    @click.stop="handleCourseClick(course)"
                                    >
                                    <div
                                        :class="$style.resizeHandleTop"
                                        @mousedown.prevent.stop="initResize(course, $event, 'top')"
                                    ></div>
                                    <span :class="$style.deleteBtn" @click="deleteCourse(course, $event)">✖</span>
                                    <strong>{{ course.activity }}</strong>
                                    <span style="font-size: 11px; font-weight: bold; margin-bottom: 2px;">
                                        ⏲ {{ formatHour(course.start_time) }} - {{ formatHour(course.end_time) }}
                                    </span>
                                    <span>{{ getActivityTypeLabel(course.type ?? '') }}</span>
                                    <span style="font-size: 10px; color: #a1a1a1;">{{ course.location }}</span>

                                    <div
                                        :class="$style.resizeHandle"
                                        @mousedown.prevent.stop="initResize(course, $event, 'bottom')"
                                    ></div>
                                 </div>
                             </template>

                         </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="showAddModal" :class="$style.modalOverlay">
            <div :class="$style.modalContent">
                <h3 style="margin-top: 0; margin-bottom: 12px;">{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}</h3>

                <!-- Scope Toggle Segmented Control -->
                <div :class="$style.scopeToggleWrapper">
                    <div 
                        :class="[$style.scopeOption, selectedEditScope === 'current' ? $style.scopeOptionActive : '']"
                        @click="selectedEditScope = 'current'"
                    >
                        Current week only
                    </div>
                    <div 
                        :class="[$style.scopeOption, selectedEditScope === 'all' ? $style.scopeOptionActive : '']"
                        @click="selectedEditScope = 'all'"
                    >
                        All weeks
                    </div>
                </div>

                <div :class="$style.inputGroup">
                    <label>Activity Name:</label>
                    <input type="text" v-model="newActivity.activity" placeholder="e.g. Consultation hours" />
                </div>

                <div :class="$style.inputGroup">
                    <label>Location:</label>
                    <input type="text" v-model="newActivity.location" placeholder="e.g. B515" />
                </div>

                <div :class="$style.inputGroup">
                    <label>Activity Type:</label>
                    <select v-model="newActivity.type">
                        <optgroup v-for="group in activityTypeGroups" :key="group.label" :label="group.label">
                            <option v-for="t in group.options" :key="t" :value="t">{{ getActivityTypeLabel(t) }}</option>
                        </optgroup>
                    </select>
                </div>

                <div style="display: flex; gap: 8px; margin-top: 12px;">
                    <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                        <label>Day:</label>
                        <select v-model="newActivity.day">
                            <option v-for="d in validDaysForCurrentWeek" :key="d" :value="d">{{ d }}</option>
                        </select>
                    </div>

                    <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                        <label>Start Time:</label>
                        <select v-model="newActivity.start_time" @change="updateModalDuration">
                            <option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
                        </select>
                    </div>

                    <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                        <label>End Time:</label>
                        <select v-model="newActivity.end_time" @change="updateModalDuration">
                            <option v-for="h in availableHours" :key="h" :value="h">{{ h }}</option>
                        </select>
                    </div>
                </div>

                <div :class="$style.inputGroup">
                    <label>Duration (hours):</label>
                    <input type="number" v-model="newActivity.duration_hours" readonly disabled/>
                </div>

                <div :class="$style.modalActions">
                    <button class="button primary" @click="saveManualActivity">Save</button>
                    <button class="button" @click="showAddModal = false">Cancel</button>
                </div>
            </div>
        </div>

        <div v-if="showEditScopeModal" :class="$style.modalOverlay">
            <div :class="$style.modalContent">
                <h3>{{ courseToDelete ? 'Delete Scope' : 'Apply Edit Scope' }}</h3>
                <p style="margin-top: 0; color: #888; line-height: 1.5;">
                    Choose whether this change should apply only to the current week or to all weeks.
                    This scope choice is captured now and will drive the week-specific behavior in the next step.
                </p>

                <div :class="$style.scopeChoices">
                    <button class="button primary" @click="confirmEditScope('current')">
                        Apply to current week only
                    </button>
                    <button :class="courseToDelete ? 'button error' : 'button'" @click="confirmEditScope('all')">
                        Apply to all weeks
                    </button>
                </div>

                <div :class="$style.modalActions">
                    <button class="button" @click="cancelEditScope">Back</button>
                </div>
            </div>
        </div>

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

.header {
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.periodBar {
    display: flex;
    flex-wrap: wrap;
    gap: 12px 16px;
    align-items: end;
    margin-bottom: 20px;
    padding: 16px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    background-color: var(--color-background-dark, #f5f5f5);
}

.periodGroup {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 150px;
}

.periodLabel {
    font-size: 14px;
    font-weight: bold;
    color: var(--color-main-text, #333);
}

.periodSelect {
    min-height: 36px;
    border-radius: 4px;
    border: 1px solid var(--color-border, #ccc);
    background-color: var(--color-main-background, #fff);
    color: var(--color-main-text, #333);
    padding: 6px 10px;
}

.periodSummary {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-left: auto;
    padding: 4px 0;
    color: var(--color-main-text, #333);
}

.periodSummary strong {
    font-size: 15px;
}

.scopeChoices {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 18px 0 8px;
}

.scopeChoices button {
    flex: 1;
    min-width: 180px;
}

.weekNavigation {
    display: flex;
    gap: 8px;
    align-items: center;
}

.weekNavButton {
    min-height: 36px;
    padding: 0 12px;
    white-space: nowrap;
}

.mainAddButton {
    font-size: 14px;
    font-weight: 600;
    padding: 8px 16px;
    border-radius: 4px;
    cursor: pointer;
    display: flex;
    align-items: center;
    gap: 6px;
}

.gridWrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    background-color: var(--color-main-background, #fff);
}

.calendarTable {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    min-width: 800px;
}

.calendarTable th, .calendarTable td {
    border: 1px solid var(--color-border-dark, #555);
}

.calendarTable th {
    padding: 8px;
    background-color: var(--color-background-dark, #f5f5f5);
    text-align: center;
    font-weight: bold;
    height: 40px;
}

.dayDate {
    margin-top: 2px;
    font-size: 11px;
    font-weight: 600;
    color: var(--color-text-maxcontrast, #666);
}

.timeColumn {
    width: 100px;
    background-color: var(--color-background-dark, #f5f5f5);
}

.timeLabel {
    padding: 8px;
    text-align: center;
    font-weight: bold;
    color: var(--color-text-maxcontrast, #333);
    background-color: var(--color-background-dark, #f5f5f5);
}

.dayColumn {
    width: calc((100% - 100px) / 7);
}

.calendarCell {
    height: 80px;
    position: relative;
    background-color: #27272e;
    padding: 0;
    cursor: pointer;
    transition: box-shadow 0.2s ease, background-color 0.2s ease;
}

.calendarCell {
    height: 80px;
    position: relative;
    background-color: #27272e;
    padding: 0;
    cursor: pointer;
    transition: background-color 0.15s ease, outline 0.15s ease;
    outline: 2px solid transparent;
    outline-offset: -2px;
}

.calendarCell:hover,
.calendarCellHovered {
    background-color: #2c2c35;
    outline: 2px solid #0082c9;
    outline-offset: -2px;
}

.disabledCell {
    background: repeating-linear-gradient(45deg, #1c1c22, #1c1c22 10px, #222228 10px, #222228 20px);
    cursor: not-allowed;
}

.disabledCell:hover {
    outline: none !important;
}

.courseCard {
    /*background-color: var(--color-primary-light, #0082c922);*/
    /*border-left: 4px solid var(--color-primary, #0082c9);*/
    border-radius: 4px;
    font-size: 12px;
    flex-direction: column;
    gap: 4px;
    display: flex;
    padding: 8px;
    width: 100%;
    overflow-y: auto; 
    overflow-x: hidden;
    word-break: break-word;
    position: relative;
    white-space: normal; 
    overflow-wrap: break-word;
}

.headerActions {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

.deleteBtn {
    position: absolute;
    top: 4px;
    right: 4px;
    cursor: pointer;
    font-size: 12px;
    font-weight: bold;
    color: var(--color-error, #e9322d);
    background: rgba(255, 255, 255, 0.8);
    border-radius: 50%;
    width: 20px;
    height: 20px;
    display: none;
    align-items: center;
    justify-content: center;
    line-height: 1;
    z-index: 20;
}

.courseCard:hover .deleteBtn {
    display: flex; 
}

.deleteBtn:hover {
    background: var(--color-error, #e9322d);
    color: #fff;
}

.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 400px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
}

.inputGroup {
    margin-top: 12px;
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.inputGroup input, .inputGroup select {
    width: 100%;
    box-sizing: border-box;
    padding: 8px;
    border-radius: 4px;
    border: 1px solid var(--color-border, #444);
    background: var(--color-background-dark, #27272e);
    color: var(--color-main-text, #fff);
}

.scopeToggleWrapper {
    display: flex;
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #444);
    border-radius: 6px;
    overflow: hidden;
    margin-bottom: 12px;
}

.scopeOption {
    flex: 1;
    text-align: center;
    padding: 8px 12px;
    font-size: 13px;
    cursor: pointer;
    color: #a1a1a1;
    transition: all 0.2s;
    font-weight: bold;
}

.scopeOptionActive {
    background-color: var(--color-primary, #0082c9);
    color: #fff;
}

.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}

.resizeHandle {
    position: absolute;
    bottom: 0;
    left: 0;
    width: 100%;
    height: 8px;
    cursor: ns-resize;
    background-color: transparent;
    border-radius: 0 0 4px 4px;
    z-index: 30;
}

.resizeHandle:hover {
    background-color: var(--color-primary, #0082c9);
}

.resizeHandleTop {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 8px;
    cursor: ns-resize;
    background-color: transparent;
    border-radius: 4px 4px 0 0;
    z-index: 30;
}

.resizeHandleTop:hover {
    background-color: var(--color-primary, #0082c9);
}
</style>