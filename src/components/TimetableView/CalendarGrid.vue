<!--
This component is responsible for rendering the calendar grid.
-->
<script setup lang="ts">
import { ref } from 'vue'
import { formatHour } from '../../utils/activityUtils'
import { getActivityTypeLabel, activityColors } from '../../constants/activities'
import type { Course } from '../../utils/activityUtils'

const props = defineProps<{
    calendarDays: Array<any> // array of objects representing the days of the week
    timeSlots: string[] // array of strings representing the time slots
    getCourseAtSlot: (day: string, time: string) => Course | undefined // function that returns the course at a given day and time
}>()

const emit = defineEmits([
    'openAddModal', // emitted when a cell is clicked to open the add modal
    'courseClick', // emitted when a course card is clicked
    'courseDelete', // emitted when a course card is deleted
    'dragStart', // emitted when a course card is dragged
    'dragEnd', // emitted when a course card is dropped
    'drop', // emitted when a course card is dropped
    'resizeStart' // emitted when a course card is resized
])

const hoveredCell = ref<string | null>(null) // keeps track of the cell the mouse is hovered over (day + hour)

/**
 * Calculates the style of the course card based on the course data.
 * @param course The course to calculate the style for.
 * @returns An object containing the style of the course card.
 */
function getCardStyle(course: Course) {
    const duration = course.duration_hours || 1 // default duration is 1 hour

    // get the colors for the activity type, default to gray if not found
    const colors = activityColors[course.type] || { bg: '#55555522', border: '#555555' }

    // return the style of the course card
    return {
        position: 'absolute' as const, // set the position of the course card
        top: '0', // set the top position of the course card
        left: '0', // set the left position of the course card
        right: '0', // set the right position of the course card
        height: `calc(${duration * 100}% + ${duration - 1}px)`, // calc the height of the course card based on the duration
        zIndex: 10, // set the z-index of the course card
        boxSizing: 'border-box' as const, // ensure the border is included in the height
        backgroundColor: colors.bg, // set the background color of the course card
        borderLeft: `4px solid ${colors.border}`, // set the border color of the course card
    }
}

/**
 * Emits the dragStart event.
 * @param event The drag event.
 * @param course The course being dragged.
 */
function onDragStart(event: DragEvent, course: Course) {
    emit('dragStart', event, course)
}

/**
 * Emits the drop event.
 * @param event The drop event.
 * @param dayKey The day key of the cell where the course is dropped.
 * @param time The time of the cell where the course is dropped.
 */
function onDrop(event: DragEvent, dayKey: string, time: string) {
    emit('drop', event, dayKey, time)
}
</script>

<template>
    <!-- main wrapper container for the calendar grid -->
    <div :class="$style.gridWrapper">
        <table :class="$style.calendarTable">
            <thead>
                <tr>
                    <th :class="$style.timeColumn">Hour \ Day</th>
                    <!-- header columns representing each day of the current week -->
                    <th v-for="day in calendarDays" :key="day.key" :class="$style.dayColumn">
                        <div>{{ day.name }}</div>
                        <div :class="$style.dayDate">
                            {{ day.dateLabel }}
                            <!-- holiday label displayed if the day is a public holiday -->
                            <span v-if="day.isHoliday" style="color: var(--color-error, #e9322d); font-size: 10px; display: block;">(Holiday)</span>
                        </div>
                    </th>
                </tr>
            </thead>
            <tbody>
                <!-- loop through all hourly time slots in the calendar -->
                <tr v-for="time in timeSlots" :key="time">
                    <td :class="$style.timeLabel">{{ time }}</td>
                    <!-- cell representing the intersection of a specific day and hour slot -->
                    <td 
                        v-for="day in calendarDays" 
                        :key="day.key" 
                        :class="[$style.calendarCell, hoveredCell === day.key + time && day.isValid ? $style.calendarCellHovered : '', !day.isValid ? $style.disabledCell : '']"
                        @click="day.isValid ? $emit('openAddModal', day.key, time) : null"
                        @mouseenter="day.isValid ? (hoveredCell = day.key + time) : null"
                        @mouseleave="hoveredCell = null"
                        @dragenter.prevent="day.isValid ? (hoveredCell = day.key + time) : null"
                        @dragover.prevent
                        @drop="day.isValid ? onDrop($event, day.key, time) : null; hoveredCell = null"
                    >
        
                         <!-- lookup and render any activity card scheduled for this time slot -->
                         <template v-for="course in [getCourseAtSlot(day.key, time)]" :key="day.key + time + 'wrapper'">
                             <div 
                                v-if="course && day.isValid" 
                                :class="$style.courseCard"
                                :style="getCardStyle(course)"
                                draggable="true"
                                @mouseenter="hoveredCell = day.key + time"
                                @dragstart="onDragStart($event, course); hoveredCell = null"
                                @dragend="$emit('dragEnd')"
                                @click.stop="$emit('courseClick', course)"
                                >
                                <!-- top edge handler to resize activity starting hour -->
                                <div
                                    :class="$style.resizeHandleTop"
                                    @mousedown.prevent.stop="$emit('resizeStart', course, $event, 'top')"
                                ></div>
                                <!-- delete button visible only when hovering over the card -->
                                <span :class="$style.deleteBtn" @click.stop="$emit('courseDelete', course, $event)">✖</span>
                                <strong>{{ course.activity }}</strong>
                                <span style="font-size: 11px; font-weight: bold; margin-bottom: 2px;">
                                    ⏲ {{ formatHour(course.start_time) }} - {{ formatHour(course.end_time) }}
                                </span>
                                <span>{{ getActivityTypeLabel(course.type ?? '') }}</span>
                                <span style="font-size: 10px; color: #a1a1a1;">{{ course.location }}</span>

                                <!-- bottom edge handler to resize activity ending hour -->
                                <div
                                    :class="$style.resizeHandle"
                                    @mousedown.prevent.stop="$emit('resizeStart', course, $event, 'bottom')"
                                ></div>
                             </div>
                         </template>
                     </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>

<style module>
/* outer wrapper layout styling */
.gridWrapper {
    width: 100%;
    overflow-x: auto;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    background-color: var(--color-main-background, #fff);
}

/* table element main grid layout styling */
.calendarTable {
    width: 100%;
    border-collapse: collapse;
    table-layout: fixed;
    min-width: 800px;
}

/* grid table cell border and structure styling */
.calendarTable th, .calendarTable td {
    border: 1px solid var(--color-border-dark, #555);
}

/* grid header cell background and alignment styling */
.calendarTable th {
    padding: 8px;
    background-color: var(--color-background-dark, #f5f5f5);
    text-align: center;
    font-weight: bold;
    height: 40px;
}

/* date info inside column header styling */
.dayDate {
    margin-top: 2px;
    font-size: 11px;
    font-weight: 600;
    color: var(--color-text-maxcontrast, #666);
}

/* left hour column width and background styling */
.timeColumn {
    width: 100px;
    background-color: var(--color-background-dark, #f5f5f5);
}

/* left hour label typography and background styling */
.timeLabel {
    padding: 8px;
    text-align: center;
    font-weight: bold;
    color: var(--color-text-maxcontrast, #333);
    background-color: var(--color-background-dark, #f5f5f5);
}

/* day column proportional width calculation styling */
.dayColumn {
    width: calc((100% - 100px) / 7);
}

/* active cell height, background and cursor styling */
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

/* active cell outline and highlight on hover styling */
.calendarCell:hover,
.calendarCellHovered {
    background-color: #2c2c35;
    outline: 2px solid var(--color-primary, #0082c9);
    outline-offset: -2px;
}

/* disabled cell background stripe pattern and cursor styling */
.disabledCell {
    background: repeating-linear-gradient(45deg, #1c1c22, #1c1c22 10px, #222228 10px, #222228 20px);
    cursor: not-allowed;
}

/* remove cell outline when cell is disabled on hover styling */
.disabledCell:hover {
    outline: none !important;
}

/* activity card main typography, flexbox and border layout styling */
.courseCard {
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
    user-select: none;
}

/* circular delete button positioning and initial hide styling */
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

/* show delete button only when hover card styling */
.courseCard:hover .deleteBtn {
    display: flex; 
}

/* delete button background transition on hover styling */
.deleteBtn:hover {
    background: var(--color-error, #e9322d);
    color: #fff;
}

/* bottom resize handle positioning and cursor styling */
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

/* bottom resize handle color indicator on hover styling */
.resizeHandle:hover {
    background-color: var(--color-primary, #0082c9);
}

/* top resize handle positioning and cursor styling */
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

/* top resize handle color indicator on hover styling */
.resizeHandleTop:hover {
    background-color: var(--color-primary, #0082c9);
}
</style>
