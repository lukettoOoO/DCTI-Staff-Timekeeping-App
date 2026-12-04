<!--
	This component is responsible for rendering the header of the calendar.
-->
<script setup lang="ts">
import { monthNames } from '../../constants/activities'

defineProps<{
	user: string // the user whose timetable is being displayed
	currentMonth: number // the current month (0-11)
	currentYear: number // the current year (YYYY)
	safeSelectedWeekIndex: number // the index of the currently selected week in the weekOptions array
	monthOptions: Array<{ label: string, value: number }> // array of available months
	yearOptions: number[] // array of available years
	weekOptions: Array<{ start: Date, end: Date, label: string }> // array of available weeks (start and end dates, and a label)
	selectedWeek: { start: Date, end: Date, label: string } | null // the currently selected week object
	weekWorkedHours: number // logged worked hours in the selected week
	weekNormedHours: number // statutory normed hours in the selected week (excluding holidays)
	monthWorkedHours: number // logged worked hours across the selected month
	monthNormedHours: number // statutory normed hours across the selected month (excluding holidays)
}>()

defineEmits([
	'resetCalendar', // resets the calendar to its initial state
	'openAddModal', // opens the add modal
	'goToDownload', // navigates to the download page
	'goToUpload', // navigates to the upload page
	'changeMonth', // changes the current month
	'changeYear', // changes the current year
	'changeWeek', // changes the current week
	'shiftWeek', // shifts the current week by a specified number of weeks
	'goToToday', // jumps directly to today's week
])
</script>

<template>
	<div>
		<!-- top row containing title, user info, and global actions -->
		<div :class="$style.header">
			<div>
				<h2>Personal Timetable View</h2>
				<p>User: <strong>{{ user || 'Authenticated user' }}</strong></p>
				<p :class="$style.infoText">
					ⓘ <strong>Info:</strong> This is your permanently saved calendar.
					Drag and drop the cards to move them, or drag the edges to resize them.
					Click on the cards to edit them.
					Click on any available slots to add new activities or use the "Add Activity" button.
					Once you edit a recurring activity and you select the option "Current week only", that activity is considered "decoupled" from the recurring series and it will not be affected by future changes to the recurring activity.
				</p>
			</div>

			<div :class="$style.headerActions">
				<!-- action buttons to manage activities and navigate between views -->
				<button class="button error" style="font-weight: bold;" @click="$emit('resetCalendar')">
					Reset
				</button>
				<button class="button" :class="$style.mainAddButton" @click="$emit('openAddModal')">
					&plus; Add Activity
				</button>
				<button class="button secondary" style="font-weight: bold;" @click="$emit('goToUpload')">
					&larr; Back: Upload Timetable
				</button>
				<button class="button primary" style="font-weight: bold;" @click="$emit('goToDownload')">
					Next: Generate Documents &rarr;
				</button>
			</div>
		</div>

		<!-- bottom row containing navigation dropdowns, controls, and live hours counters -->
		<div :class="$style.periodBar">
			<!-- month selector dropdown -->
			<div :class="$style.periodGroup">
				<label :class="$style.periodLabel">Month</label>
				<select :class="[$style.periodSelect, $style.monthSelect]" :value="currentMonth" @change="$emit('changeMonth', $event)">
					<option v-for="option in monthOptions" :key="option.value" :value="option.value">
						{{ option.label }}
					</option>
				</select>
			</div>

			<!-- year selector dropdown -->
			<div :class="$style.periodGroup">
				<label :class="$style.periodLabel">Year</label>
				<select :class="[$style.periodSelect, $style.yearSelect]" :value="currentYear" @change="$emit('changeYear', $event)">
					<option v-for="year in yearOptions" :key="year" :value="year">
						{{ year }}
					</option>
				</select>
			</div>

			<!-- week selector dropdown -->
			<div :class="$style.periodGroup">
				<label :class="$style.periodLabel">Week</label>
				<select :class="[$style.periodSelect, $style.weekSelect]" :value="safeSelectedWeekIndex" @change="$emit('changeWeek', $event)">
					<option v-for="(week, index) in weekOptions" :key="week.label + index" :value="index">
						Week {{ index + 1 }}: {{ week.label }}
					</option>
				</select>
			</div>

			<!-- continuous week step and today navigation buttons -->
			<div :class="$style.weekNavigation">
				<button
					class="button"
					:class="$style.weekNavButton"
					type="button"
					:disabled="currentYear <= 2000 && currentMonth === 0 && safeSelectedWeekIndex === 0"
					@click="$emit('shiftWeek', -1)">
					&larr; Prev week
				</button>
				<button
					class="button"
					:class="$style.weekNavButton"
					type="button"
					title="Jump to current week"
					@click="$emit('goToToday')">
					Today
				</button>
				<button
					class="button"
					:class="$style.weekNavButton"
					type="button"
					:disabled="currentYear >= 2100 && currentMonth === 11 && safeSelectedWeekIndex >= weekOptions.length - 1"
					@click="$emit('shiftWeek', 1)">
					Next week &rarr;
				</button>
			</div>

			<!-- selected period details text summary and live worked/normed hours pills -->
			<div :class="$style.periodSummary">
				<div :class="$style.periodTitleRow">
					<strong>{{ monthNames[currentMonth] }} {{ currentYear }}</strong>
					<span v-if="selectedWeek">Week {{ safeSelectedWeekIndex + 1 }}: {{ selectedWeek.label }}</span>
				</div>
				<div :class="$style.hoursBadges">
					<span
						:class="[$style.hoursPill, weekNormedHours > 0 && weekWorkedHours >= weekNormedHours ? $style.hoursPillComplete : '']"
						title="Logged hours vs statutory normed hours in the selected week (excluding holidays)">
						Week: <strong>{{ weekWorkedHours }}</strong> / {{ weekNormedHours }} h
					</span>
					<span
						:class="[$style.hoursPill, monthNormedHours > 0 && monthWorkedHours >= monthNormedHours ? $style.hoursPillComplete : '']"
						title="Logged hours vs statutory normed hours in the selected month (excluding holidays)">
						Month: <strong>{{ monthWorkedHours }}</strong> / {{ monthNormedHours }} h
					</span>
				</div>
			</div>
		</div>
	</div>
</template>

<style module>
/* top header row layout styling */
.header {
	margin-bottom: 24px;
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: center;
	gap: 16px;
}

.infoText {
	color: var(--color-text-maxcontrast, #666);
	font-size: 13px;
	max-width: 600px;
	margin-top: 4px;
	line-height: 1.45;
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
	flex-wrap: nowrap;
	gap: 8px 10px;
	align-items: flex-end;
	margin-bottom: 20px;
	padding: 12px 16px;
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	background-color: var(--color-background-dark, #f5f5f5);
}

@media (max-width: 900px) {
	.periodBar {
		flex-wrap: wrap;
	}
}

/* individual date select component wrapper */
.periodGroup {
	display: flex;
	flex-direction: column;
	gap: 4px;
	min-width: 0;
}

/* label styling for selectors */
.periodLabel {
	font-size: 12px;
	line-height: 1.2;
	font-weight: bold;
	color: var(--color-main-text, #333);
}

/* select element custom styling */
.periodSelect {
	min-height: 34px;
	margin: 0;
	border-radius: 4px;
	border: 1px solid var(--color-border, #ccc);
	background-color: var(--color-main-background, #fff);
	color: var(--color-main-text, #333);
	padding: 4px 8px;
	font-size: 13px;
}

.monthSelect {
	min-width: 112px;
}

.yearSelect {
	min-width: 76px;
}

.weekSelect {
	min-width: 165px;
}

/* container styling for prev, today, and next week buttons */
.weekNavigation {
	display: flex;
	gap: 6px;
	align-items: center;
	flex-shrink: 0;
}

/* individual navigation button styling */
.weekNavButton {
	min-height: 34px;
	margin: 0;
	padding: 0 9px;
	font-size: 12.5px;
	white-space: nowrap;
}

/* summary details container alignment and layout */
.periodSummary {
	display: flex;
	flex-direction: column;
	align-items: flex-end;
	gap: 4px;
	margin-inline-start: auto;
	padding: 0;
	color: var(--color-main-text, #333);
	flex-shrink: 0;
	white-space: nowrap;
}

.periodTitleRow {
	display: flex;
	flex-wrap: nowrap;
	gap: 6px;
	align-items: baseline;
	justify-content: flex-end;
	font-size: 13px;
}

/* summary title strong text font size styling */
.periodTitleRow strong {
	font-size: 14px;
}

.hoursBadges {
	display: flex;
	flex-wrap: nowrap;
	gap: 6px;
	justify-content: flex-end;
}

.hoursPill {
	font-size: 11.5px;
	padding: 2px 8px;
	border-radius: var(--border-radius-pill, 16px);
	border: 1px solid var(--color-border, #ccc);
	background-color: var(--color-main-background, #fff);
	color: var(--color-main-text, #222);
	white-space: nowrap;
}

.hoursPillComplete {
	border-color: var(--color-success, #46ba61);
}
</style>
