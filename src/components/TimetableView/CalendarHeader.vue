<!--
 This component is responsible for rendering the header of the calendar.
-->
<script setup lang="ts">
import { monthNames } from '../../constants/activities'

const props = defineProps<{
    user: string // the user whose timetable is being displayed
    currentMonth: number // the current month (0-11)
    currentYear: number // the current year (YYYY)
    safeSelectedWeekIndex: number // the index of the currently selected week in the weekOptions array
    monthOptions: Array<{label: string, value: number}> // array of available months
    yearOptions: number[] // array of available years
    weekOptions: Array<{start: Date, end: Date, label: string}> // array of available weeks (start and end dates, and a label)
    selectedWeek: {start: Date, end: Date, label: string} | null // the currently selected week object
}>()

const emit = defineEmits([
    'resetCalendar', // resets the calendar to its initial state
    'openAddModal', // opens the add modal
    'goToDownload', // navigates to the download page
    'goToUpload', // navigates to the upload page
    'changeMonth', // changes the current month
    'changeYear', // changes the current year
    'changeWeek', // changes the current week
    'shiftWeek' // shifts the current week by a specified number of weeks
])
</script>

<template>
    <div>
        <!-- top row containing title, user info, and global actions -->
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
                <!-- action buttons to manage activities and navigate between views -->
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

        <!-- bottom row containing navigation dropdowns and controls -->
        <div :class="$style.periodBar">
            <!-- month selector dropdown -->
            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Month</label>
                <select :class="$style.periodSelect" :value="currentMonth" @change="$emit('changeMonth', $event)">
                    <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                        {{ option.label }}
                    </option>
                </select>
            </div>

            <!-- year selector dropdown -->
            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Year</label>
                <select :class="$style.periodSelect" :value="currentYear" @change="$emit('changeYear', $event)">
                    <option v-for="year in yearOptions" :key="year" :value="year">
                        {{ year }}
                    </option>
                </select>
            </div>

            <!-- week selector dropdown -->
            <div :class="$style.periodGroup">
                <label :class="$style.periodLabel">Week</label>
                <select :class="$style.periodSelect" :value="safeSelectedWeekIndex" @change="$emit('changeWeek', $event)">
                    <option v-for="(week, index) in weekOptions" :key="week.label + index" :value="index">
                        Week {{ index + 1 }}: {{ week.label }}
                    </option>
                </select>
            </div>

            <!-- week step navigation buttons -->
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

            <!-- selected period details text summary -->
            <div :class="$style.periodSummary">
                <strong>{{ monthNames[currentMonth] }} {{ currentYear }}</strong>
                <span v-if="selectedWeek">Week {{ safeSelectedWeekIndex + 1 }}: {{ selectedWeek.label }}</span>
            </div>
        </div>
    </div>
</template>

<style module>
/* top header row layout styling */
.header {
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

/* global action buttons container styling */
.headerActions {
    display: flex;
    flex-direction: row;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 12px;
}

/* main add activity button styling */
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

/* bottom layout panel containing date selectors and navigation controls */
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

/* individual date select component wrapper */
.periodGroup {
    display: flex;
    flex-direction: column;
    gap: 6px;
    min-width: 150px;
}

/* label styling for selectors */
.periodLabel {
    font-size: 14px;
    font-weight: bold;
    color: var(--color-main-text, #333);
}

/* select element custom styling */
.periodSelect {
    min-height: 36px;
    border-radius: 4px;
    border: 1px solid var(--color-border, #ccc);
    background-color: var(--color-main-background, #fff);
    color: var(--color-main-text, #333);
    padding: 6px 10px;
}

/* container styling for prev and next week buttons */
.weekNavigation {
    display: flex;
    gap: 8px;
    align-items: center;
}

/* individual navigation button styling */
.weekNavButton {
    min-height: 36px;
    padding: 0 12px;
    white-space: nowrap;
}

/* summary details container alignment and layout */
.periodSummary {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-left: auto;
    padding: 4px 0;
    color: var(--color-main-text, #333);
}

/* summary title strong text font size styling */
.periodSummary strong {
    font-size: 15px;
}
</style>
