<script setup lang="ts">

interface Course {
    day: string
    start_time: string
}

const props = defineProps({
    courses: {
        type: Array as () => Course[],
        default: () => []
    }
})

const daysOfWeek = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']
const timeSlots = [
    '08:00', '09:00', '10:00', '11:00', '12:00', '13:00', 
    '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', 
    '20:00', '21:00'
]

// function that looks up an activity at a given day and time slot
function getCourseAtSlot(day: String, time: String) {
    // returns first course found that matches the parameters
    return props.courses.find((course: Course) => course.day === day && course.start_time === time)
}

</script>

<template>
    <div style="padding: 24px; max-width: 1400px; margin: 0 auto;">
        <h2>Timetable View</h2>
        <p>Data from previous step: {{ props.courses.length }} courses</p>
    </div>
</template>