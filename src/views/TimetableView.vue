<script setup lang="ts">
import { ref, onMounted, watch, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'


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

const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
const timeSlots = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', 
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', 
    '20:00', '21:00'
]

async function fetchCoursesFromDB() {
    if(!props.user) return

    try {
        const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
        if(response.data && response.data.activities) {
            localCourses.value = response.data.activities
        }
    } catch(e) {
        console.error('Error fetching activities from database:', e)
    }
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

// function to calculate the height of an activity card based on its duration in hours
function getCardStyle(course: Course) {
    const duration = course.duration_hours || 1 // default to 1 hour if duration is not provided

    return {
        position: 'absolute' as const,
        top: '0',
        left: '0',
        right: '0',
        // if activity is one hour, then 100%, if it is two hours, then 200% + 1px for the border between cells
        height: `calc(${duration * 100}% + ${duration - 1}px)`,
        zIndex: 10,
        boxSizing: 'border-box' as const,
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
const newActivity = ref<Partial<Course>>({
    activity: '',
    type: 'Alte activități',
    location: '',
    day: 'Monday',
    start_time: '08:00',
    end_time: '09:00',
    duration_hours: 1
})
const activityTypes = [
    'Curs', 'Seminar', 'Laborator', 'Proiect', 'cap. A II', 'cap. B', 'cap. C',
    'Deplasare internă', 'Deplasare externă', 'Nu se aplică', 'Concediu de odihnă',
    'Concediu medical', 'Concediu fără salariu', 'Concediu creștere copil',
    'Concediu de maternitate', 'Absențe nemotivate'
]

function calculateDuration(start?: string, end?: string): number {
    if(!start || !end) return 0
    const startHour = parseInt(start.split(':')[0] ?? '0', 10)
    const endHour = parseInt(end.split(':')[0] ?? '0', 10)
    return Math.max(0, endHour - startHour)
}

function updateModalDuration() {
    newActivity.value.duration_hours = calculateDuration(newActivity.value.start_time, newActivity.value.end_time)
}

function openAddModal(day: string, time: string) {
    const existingCourse = getCourseAtSlot(day, time)
    if(existingCourse) {
        openEditModal(existingCourse)
        return
    }

    const startHourNum = parseInt(time.split(':')[0] || '0', 10)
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
    newActivity.value = { ...course }
    showAddModal.value = true
}

async function saveManualActivity() {
    if(newActivity.value.activity && newActivity.value.type && newActivity.value.start_time && newActivity.value.end_time) {
        
        const existing = getCourseAtSlot(newActivity.value.day!, newActivity.value.start_time!)
        if(existing && existing !== editingCourse.value) {
            alert('There is already an activity at this time slot.')
            return
        }

        try {
            // send array to db
            const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), newActivity.value)
            
            if (response.data && response.data.success) {
                // if id is not returned from the backend, it means an existing activity is being edited, so there is no need to add it to the list again, just update the existing one
                if (!editingCourse.value) {
                    newActivity.value.id = response.data.activity_id
                    localCourses.value.push({ ...newActivity.value } as Course)
                } else {
                    const index = localCourses.value.findIndex(c => c === editingCourse.value)
                    if(index !== -1) {
                        localCourses.value[index] = { ...newActivity.value } as Course
                    }
                }
            }

            showAddModal.value = false
            editingCourse.value = null
        } catch (error) {
            alert("Could not save the activity in Database!")
            console.error(error)
        }

    } else {
        alert('Please fill in Activity Name, Type, and Duration!')
    }
}

async function deleteCourse(courseToDelete: Course, event: Event) {
    event.stopPropagation()

    if(confirm(`Are you sure you want to delete the activity "${courseToDelete.activity}"?`)) {
        try {
            if(courseToDelete.id !== undefined && courseToDelete.id !== null) {
                // if course is from the db, delete also from backend
                await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${courseToDelete.id}`))
            }

            const index = localCourses.value.findIndex(c => c === courseToDelete)
            if(index !== -1) {
                localCourses.value.splice(index, 1)
            }

        } catch (error) {
            console.error('Error deleting course:', error)
            alert("Could not delete the activity from Database!")
        }
    }
}

// calendar courses
const localCourses = ref<Course[]>([])

async function initializeCourses() {
    if (!props.user) {
        localCourses.value = []
        return
    }
    
    // get what is already stored in the database for this user and set it as the initial courses to be displayed on the calendar
    await fetchCoursesFromDB()

    // if user came from step 1 with new courses from an excel file
    // verify if those coursess aren't already in the list, and save them
    if(props.courses && props.courses.length > 0) {
        const myExcelCourses = props.courses.filter(course => isMyCourse(course.staff, props.user))

        for(const ec of myExcelCourses) {
            const isDuplicate = localCourses.value.find(c => 
                c.activity === ec.activity &&
                c.type === ec.type &&
                c.location === ec.location &&
                c.day === ec.day &&
                c.start_time === ec.start_time &&
                c.end_time === ec.end_time
            )
            if(!isDuplicate) {
                // save hidden in db
                try {
                    const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), ec)
                    if(resp.data && resp.data.success) {
                        ec.id = resp.data.activityId
                        localCourses.value.push(ec)
                }
                } catch (error) {
                    console.error('Error saving course:', error)
                }
            }
        }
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

function getCourseAtSlot(day: string, time: string) {
    return localCourses.value.find((course: Course) => course.day === day && course.start_time === time)
}

function openGenericAddModal() {
    editingCourse.value = null
    newActivity.value = {
        activity: '',
        type: 'Curs',
        location: '',
        day: 'Monday',
        start_time: '08:00',
        end_time: '09:00',
        duration_hours: 1,
        staff: props.user
    }
    showAddModal.value = true
}

</script>

<template>
    <div :class="$style.calendarContainer">
        <div :class="$style.header">
            <div>
                <h2>Timetable View</h2>
                <p>User: <strong>{{ props.user }}</strong></p>
            </div>
            
            <div :class="$style.headerActions">
                <button class="button primary" @click="openGenericAddModal" :class="$style.mainAddButton">
                    &plus; Add Activity
                </button>                
                <p>Click on an activity to edit it.</p>
            </div>
        </div>

        <div :class="$style.gridWrapper">
            <table :class="$style.calendarTable">
                <thead>
                    <tr>
                        <th :class="$style.timeColumn">Hour \ Day</th>
                        <th v-for="day in daysOfWeek" :key="day" :class="$style.dayColumn">
                            {{ day }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="time in timeSlots" :key="time">
                        <td :class="$style.timeLabel">{{ time }}</td>
                        <!-- for each day at current time slot, display a cell-->
                         <td 
                            v-for="day in daysOfWeek" 
                            :key="day" 
                            :class="$style.calendarCell"
                            @click="openAddModal(day, time)"
                         >
                            
                            <!-- if there is an activity at this time slot, display it -->
                             <div 
                                v-if="getCourseAtSlot(day, time)" 
                                :class="$style.courseCard"
                                :style="getCardStyle(getCourseAtSlot(day, time)!)"
                                @click.stop="openEditModal(getCourseAtSlot(day, time)!)"
                             >
                                <span :class="$style.deleteBtn" @click="deleteCourse(getCourseAtSlot(day, time)!, $event)">✖</span>
                                <strong>{{ getCourseAtSlot(day, time)?.activity }}</strong>
                                <span>{{ getCourseAtSlot(day, time)?.type }}</span>
                                <span style="font-size: 10px; color: #a1a1a1;">{{ getCourseAtSlot(day, time)?.location }}</span>
                             </div>

                         </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div v-if="showAddModal" :class="$style.modalOverlay">
            <div :class="$style.modalContent">
                <h3>{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}</h3>
                
                <div :class="$style.inputGroup">
                    <label>Activity Name:</label>
                    <input type="text" v-model="newActivity.activity" placeholder="e.g. Consultații" />
                </div>

                <div :class="$style.inputGroup">
                    <label>Location:</label>
                    <input type="text" v-model="newActivity.location" placeholder="e.g. B515" />
                </div>

                <div :class="$style.inputGroup">
                    <label>Activity Type:</label>
                    <select v-model="newActivity.type">
                        <option v-for="t in activityTypes" :key="t" :value="t">{{ t }}</option>
                    </select>
                </div>

                <div style="display: flex; gap: 8px; margin-top: 16px;">
                    <div :class="$style.inputGroup" style="margin-top: 0; flex: 1;">
                        <label>Day:</label>
                        <select v-model="newActivity.day">
                            <option v-for="d in daysOfWeek" :key="d" :value="d">{{ d }}</option>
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
    transition: box-shadow 0.2s ease;
}

.calendarCell:hover {
    box-shadow: inset 0 0 0 2px var(--color-primary, #0082c9); 
    background-color: #2c2c35;
}

.courseCard {
    background-color: var(--color-primary-light, #0082c922);
    border-left: 4px solid var(--color-primary, #0082c9);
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
    margin-top: 16px;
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

.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}
</style>