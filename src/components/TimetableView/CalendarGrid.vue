<template>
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
                                <div
                                    :class="$style.resizeHandleTop"
                                    @mousedown.prevent.stop="$emit('resizeStart', course, $event, 'top')"
                                ></div>
                                <span :class="$style.deleteBtn" @click.stop="$emit('courseDelete', course, $event)">✖</span>
                                <strong>{{ course.activity }}</strong>
                                <span style="font-size: 11px; font-weight: bold; margin-bottom: 2px;">
                                    ⏲ {{ formatHour(course.start_time) }} - {{ formatHour(course.end_time) }}
                                </span>
                                <span>{{ getActivityTypeLabel(course.type ?? '') }}</span>
                                <span style="font-size: 10px; color: #a1a1a1;">{{ course.location }}</span>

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

<script setup lang="ts">
import { ref } from 'vue'
import { formatHour } from '../../utils/activityUtils'
import { getActivityTypeLabel, activityColors } from '../../constants/activities'
import type { Course } from '../../utils/activityUtils'

const props = defineProps<{
    calendarDays: Array<any>
    timeSlots: string[]
    getCourseAtSlot: (day: string, time: string) => Course | undefined
}>()

const emit = defineEmits([
    'openAddModal', 
    'courseClick', 
    'courseDelete', 
    'dragStart', 
    'dragEnd', 
    'drop', 
    'resizeStart'
])

const hoveredCell = ref<string | null>(null)

function getCardStyle(course: Course) {
    const duration = course.duration_hours || 1

    const colors = activityColors[course.type] || { bg: '#55555522', border: '#555555' }

    return {
        position: 'absolute' as const,
        top: '0',
        left: '0',
        right: '0',
        height: `calc(${duration * 100}% + ${duration - 1}px)`,
        zIndex: 10,
        boxSizing: 'border-box' as const,
        backgroundColor: colors.bg,
        borderLeft: `4px solid ${colors.border}`,
    }
}

function onDragStart(event: DragEvent, course: Course) {
    emit('dragStart', event, course)
}

function onDrop(event: DragEvent, dayKey: string, time: string) {
    emit('drop', event, dayKey, time)
}
</script>

<style module>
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
    transition: background-color 0.15s ease, outline 0.15s ease;
    outline: 2px solid transparent;
    outline-offset: -2px;
}

.calendarCell:hover,
.calendarCellHovered {
    background-color: #2c2c35;
    outline: 2px solid var(--color-primary, #0082c9);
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
