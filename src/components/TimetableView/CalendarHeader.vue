<template>
    <div>
        <div :class="$style.header">
            <div>
                <h2>Personal Timetable View</h2>
                <p>User: <strong>{{ user }}</strong></p>
                <p style="color: #888; font-size: 13px; max-width: 600px; margin-top: 4px;">
                    ⓘ <strong>Info:</strong> This is your permanently saved calendar.
                    Drag and drop the cards to move them, or drag the edges to resize them.
                    Click on the cards to edit them.
                    Click on any available slots to add new activities or use the "Add Activity" button.
                </p>
            </div>
            
            <div :class="$style.headerActions">
                <button class="button error" @click="$emit('resetCalendar')" style="font-weight: bold;">
                     Reset
                </button>
                <button class="button" @click="$emit('openAddModal')" :class="$style.mainAddButton">
                    &plus; Add Activity
                </button>  
                <button class="button primary" @click="$emit('goToDownload')" style="font-weight: bold;">
                    Next: Generate Documents &rarr;
                </button>
                <button class="button secondary" @click="$emit('goToUpload')" style="font-weight: bold;">
                    &larr; Back: Upload Timetable
                </button>              
            </div>
        </div>

        <div :class="$style.periodBar">
            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Month</label>
                <select :class="$style.periodSelect" :value="currentMonth" @change="$emit('changeMonth', $event)">
                    <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>

            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Year</label>
                <select :class="$style.periodSelect" :value="currentYear" @change="$emit('changeYear', $event)">
                    <option v-for="year in yearOptions" :key="year" :value="year">
                        {{ year }}
                    </option>
                </select>
            </div>

            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Week</label>
                <select :class="$style.periodSelect" :value="safeSelectedWeekIndex" @change="$emit('changeWeek', $event)">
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
                    @click="$emit('shiftWeek', -1)"
                >
                    &larr; Prev week
                </button>
                <button
                    class="button"
                    :class="$style.weekNavButton"
                    type="button"
                    :disabled="safeSelectedWeekIndex >= weekOptions.length - 1"
                    @click="$emit('shiftWeek', 1)"
                >
                    Next week &rarr;
                </button>
            </div>

            <div :class="$style.periodSummary">
                <strong>{{ monthNames[currentMonth] }} {{ currentYear }}</strong>
                <span v-if="selectedWeek">Week {{ safeSelectedWeekIndex + 1 }}: {{ selectedWeek.label }}</span>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { monthNames } from '../../constants/activities'

const props = defineProps<{
    user: string
    currentMonth: number
    currentYear: number
    safeSelectedWeekIndex: number
    monthOptions: Array<{label: string, value: number}>
    yearOptions: number[]
    weekOptions: Array<{start: Date, end: Date, label: string}>
    selectedWeek: {start: Date, end: Date, label: string} | null
}>()

const emit = defineEmits([
    'resetCalendar', 
    'openAddModal', 
    'goToDownload', 
    'goToUpload', 
    'changeMonth', 
    'changeYear', 
    'changeWeek', 
    'shiftWeek'
])
</script>

<style module>
.header {
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.headerActions {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;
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
</style>
