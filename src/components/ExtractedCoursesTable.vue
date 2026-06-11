<template>
    <div :class="$style.coursesContainer">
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
                    <tr v-for="(course, index) in filteredCoursesList" :key="index">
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

<script setup lang="ts">
import { ref, computed } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { activityTypeGroups, availableHours, daysOfWeek } from '../constants/activities'
import { calculateDuration, isMyCourse } from '../utils/courseUtils'
import type { Course } from '../utils/courseUtils'

const props = defineProps<{
    coursesList: Course[],
    currentUser: string
}>()

const emit = defineEmits(['update:coursesList'])

const internalCourses = computed({
    get: () => props.coursesList,
    set: (val) => emit('update:coursesList', val)
})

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
    duration_hours: 2 
})
const showOnlyMyCourses = ref<boolean>(false)
const searchQuery = ref<string>('')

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

function checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1): boolean {
    const myCourses = internalCourses.value.filter((c, idx) => isMyCourse(c.staff, props.currentUser) && idx !== excludeIndex)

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

const filteredCoursesList = computed(() => {
    let list = internalCourses.value

    if (showOnlyMyCourses.value && props.currentUser) {
        list = list.filter(course => isMyCourse(course.staff, props.currentUser))
    }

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

function getOriginalIndex(fileredIndex: number): number {
    const targetCourse = filteredCoursesList.value[fileredIndex]
    return internalCourses.value.findIndex(course => course === targetCourse)
}
    
async function deleteCourse(index: number) {
    const realIndex = getOriginalIndex(index)
    if(realIndex !== -1) {
        const courseToDelete = internalCourses.value[realIndex]
        if (!courseToDelete) {
            return
        }

        if (courseToDelete.id) {
            try {
                await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${courseToDelete.id}`))
            } catch (error: any) {
                const msg = error.response?.data?.error || error.message || 'Unknown error'
                alert("Database deletion failed! Error: " + msg)
                return
            }
        }
        const updated = [...internalCourses.value]
        updated.splice(realIndex, 1)
        internalCourses.value = updated
        showToast("Activity deleted.")
    }
}

function startEdit(index: number) {
    const realIndex = getOriginalIndex(index)
    if(realIndex !== -1) {
        editingIndex.value = realIndex
        editForm.value = { ...internalCourses.value[realIndex] }
    }
}

async function saveEdit() {
    if(editingIndex.value !== null) {
        const originalCourse = internalCourses.value[editingIndex.value]
        if (!originalCourse) {
            editingIndex.value = null
            editForm.value = {}
            showToast("Original activity not found.")
            return
        }

        if (editForm.value.start_time && editForm.value.end_time) {
            const startHour = parseInt(editForm.value.start_time.split(':')[0] ?? '0', 10)
            const endHour = parseInt(editForm.value.end_time.split(':')[0] ?? '0', 10)
            if (startHour >= endHour) {
                showToast("Start time must be before end time!")
                return
            }
        }

        const updatedCourse = { ...originalCourse, ...editForm.value } as Course

        if (isMyCourse(updatedCourse.staff, props.currentUser)) {
            try {
                const resp = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), updatedCourse)
                if (resp.data && resp.data.success) {
                    updatedCourse.id = resp.data.activity_id
                }
            } catch (error: any) {
                const msg = error.response?.data?.error || error.message || 'Unknown error'
                alert("Could not add activity to database! Error: " + msg)
                return
            }
        } 
        else if (originalCourse.id) {
            try {
                await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${originalCourse.id}`))
                updatedCourse.id = undefined
            } catch (error) {
                console.error("Error deleting activity from database!", error)
            }
        }

        const updated = [...internalCourses.value]
        updated[editingIndex.value] = updatedCourse
        internalCourses.value = updated
        editingIndex.value = null
        editForm.value = {}
        showToast("Activity updated.")
    }
}

function cancelEdit() {
    editingIndex.value = null
    editForm.value = {}
}

function addCourse() {
    if (newCourse.value.activity && newCourse.value.staff) {
        const startHour = parseInt(newCourse.value.start_time?.split(':')[0] ?? '0', 10)
        const endHour = parseInt(newCourse.value.end_time?.split(':')[0] ?? '0', 10)
        if (startHour >= endHour) {
            showToast("Start time must be before end time!")
            return
        }
        
        const updated = [...internalCourses.value]
        updated.push(newCourse.value as Course)
        internalCourses.value = updated

        newCourse.value = { activity: '', staff: '', location: '', type: 'Curs', day: 'Monday', start_time: '08:00', end_time: '10:00', duration_hours: 2 }
    }
}

async function claimCourse(course: Course, index: number) {
    const realIndex = getOriginalIndex(index)
    if (realIndex === -1) return

    const startHour = parseInt(course.start_time.split(':')[0] ?? '0', 10)
    const endHour = parseInt(course.end_time.split(':')[0] ?? '0', 10)

    if (checkOverlap(course.day, startHour, endHour, realIndex)) {
        alert("You cannot claim this activity! It overlaps with a course you already have in your schedule for that day and time.")
        return
    }

    try {
        const courseToSave = {
            ...course,
            staff: props.currentUser
        }

        const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), courseToSave)

        if(response.data && response.data.success) {
            const updated = [...internalCourses.value]
            const target = updated[realIndex]
            if (target) {
                target.staff = props.currentUser
                target.id = response.data.activity_id
            }
            internalCourses.value = updated
            showToast(`Activity "${course.activity}" was added to your calendar.`);
        }
    } catch (error: any) {
        const msg = error.response?.data?.error || error.message || 'Unknown error'
        alert("Could not claim activity! Error: " + msg);
    }
}
</script>

<style module>
.coursesContainer {
    margin-top: 32px;
    width: 100%;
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

.inputGroup {
    display: flex;
    align-items: center;
    gap: 12px;
}

.tableWrapper {
    max-height: 400px;
    overflow-y: auto;
    overflow-x: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 4px);
    position: relative;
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

.actionsCells {
    display: flex;
    gap: 4px;
    align-items: center;
}
</style>
