<!--
This is the LeavePeriods component. It handles the selection and live validation of leave periods
for the Concedii Cd summary table on the Zile_libere+CO sheet of the Monthly Timesheet.
-->
<script setup lang="ts">
import { computed } from 'vue'
import { getWorkingDaysCount } from '../../utils/dateUtils'

// props received from the parent view component
const props = defineProps<{
	leavePeriods: Array<{ start: string, end: string }> // list of leave periods
	includeCatholicEaster?: boolean // whether Catholic Easter/Pentecost holidays count when previewing working days
}>()

// emits for two-way bindings (v-model)
const emit = defineEmits([
	'update:leavePeriods',
])

// two-way computed property for the leave periods array
const internalLeavePeriods = computed({
	get: () => props.leavePeriods,
	set: (val) => emit('update:leavePeriods', val),
})

/**
 * Evaluates validation state and working-day count for a single leave period row.
 * @param leave - Object containing start and end ISO date strings.
 * @param leave.start - Leave start date ("YYYY-MM-DD").
 * @param leave.end - Leave end date ("YYYY-MM-DD").
 * @return Status descriptor with status ('empty' | 'incomplete' | 'invalid' | 'valid'), workingDays, and message.
 */
function evaluateLeave(leave: { start: string, end: string }): {
	status: 'empty' | 'incomplete' | 'invalid' | 'valid'
	workingDays: number | null
	message: string
} {
	const hasStart = leave.start.trim() !== ''
	const hasEnd = leave.end.trim() !== ''
	if (!hasStart && !hasEnd) {
		return { status: 'empty', workingDays: null, message: '' }
	}
	if (!hasStart || !hasEnd) {
		return { status: 'incomplete', workingDays: null, message: 'Select both start and end dates' }
	}
	const workingDays = getWorkingDaysCount(leave.start, leave.end, Boolean(props.includeCatholicEaster))
	if (workingDays === null) {
		return { status: 'invalid', workingDays: null, message: 'End date must be on or after start date' }
	}
	return {
		status: 'valid',
		workingDays,
		message: `${workingDays} working ${workingDays === 1 ? 'day' : 'days'}`,
	}
}

// count of valid leave periods so the aggregate pill is rendered only when summing 2+ periods
const validLeavePeriodCount = computed(() => {
	let count = 0
	for (const leave of internalLeavePeriods.value) {
		if (evaluateLeave(leave).status === 'valid') {
			count++
		}
	}
	return count
})

// total working days across all valid leave periods
const totalValidLeaveDays = computed(() => {
	let sum = 0
	for (const leave of internalLeavePeriods.value) {
		const res = evaluateLeave(leave)
		if (res.status === 'valid' && res.workingDays !== null) {
			sum += res.workingDays
		}
	}
	return sum
})

// adds a new empty leave period to the array
function addLeavePeriod(): void {
	const updated = [...internalLeavePeriods.value]
	updated.push({ start: '', end: '' })
	internalLeavePeriods.value = updated
}

// removes a leave period at a given index from the array
function removeLeavePeriod(index: number): void {
	const updated = [...internalLeavePeriods.value]
	updated.splice(index, 1)
	internalLeavePeriods.value = updated
}
</script>

<template>
	<!-- container for the leave periods section -->
	<div :class="$style.settingsSection">
		<!-- section title -->
		<h3 style="margin-top: 0;">
			Leave Periods (Concedii Cd)
		</h3>
		<!-- helper explanation clarifying exact Excel sheet scope -->
		<p :class="$style.helperText">
			Leave periods entered here populate only the <strong>Concedii Cd</strong> summary table on the
			<code>Zile_libere+CO</code> sheet of the Monthly Timesheet (they do not modify daily cells in the Annex or main <code>Pontaj</code> grid).
		</p>
		<!-- loop through each leave period -->
		<div v-for="(leave, index) in internalLeavePeriods" :key="index" :class="$style.leaveRow">
			<div :class="$style.leaveItem">
				<!-- leave start date input -->
				<input
					v-model="leave.start"
					type="date"
					aria-label="Leave start date"
					:class="[$style.periodInput, evaluateLeave(leave).status === 'invalid' ? $style.inputError : '']">
				<span :class="$style.separator">to</span>
				<!-- leave end date input -->
				<input
					v-model="leave.end"
					type="date"
					aria-label="Leave end date"
					:class="[$style.periodInput, evaluateLeave(leave).status === 'invalid' ? $style.inputError : '']">
				<!-- delete button for the current leave period -->
				<button
					type="button"
					class="button error"
					style="margin-left: 12px;"
					title="Delete row"
					@click="removeLeavePeriod(index)">
					✖
				</button>
			</div>

			<!-- live working-days / validation feedback badge -->
			<div v-if="evaluateLeave(leave).message !== ''" :class="$style.feedbackRow">
				<span
					:class="[
						$style.feedbackBadge,
						evaluateLeave(leave).status === 'invalid' ? $style.feedbackError : '',
						evaluateLeave(leave).status === 'incomplete' ? $style.feedbackWarning : '',
						evaluateLeave(leave).status === 'valid' ? $style.feedbackValid : '',
					]">
					{{ evaluateLeave(leave).message }}
				</span>
			</div>
		</div>

		<!-- footer bar with add button and total working-day summary pill -->
		<div :class="$style.footerBar">
			<!-- button to add a new leave period -->
			<button type="button" class="button" @click="addLeavePeriod">
				&plus; Add Leave Period
			</button>
			<span v-if="validLeavePeriodCount > 1" :class="$style.totalDaysPill">
				Total leave working days (Concedii Cd): <strong>{{ totalValidLeaveDays }}</strong>
			</span>
		</div>
	</div>
</template>

<style module>
/* wrapper style for the leave periods settings card (theme-adaptive Light & Dark) */
.settingsSection {
	background-color: var(--color-background-dark, #f5f5f5);
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	padding: 24px;
	margin-bottom: 24px;
	color: var(--color-main-text, #222);
}

.helperText {
	color: var(--color-text-maxcontrast, #555);
	font-size: 13px;
	margin-bottom: 16px;
	line-height: 1.45;
}

.leaveRow {
	margin-bottom: 12px;
}

/* flex container for date inputs and the delete button */
.leaveItem {
	display: flex;
	align-items: center;
}

.separator {
	color: var(--color-main-text, #222);
	margin: 0 8px;
	font-weight: 500;
}

/* styling for input date fields */
.periodInput {
	width: 100% !important;
	max-width: 100% !important;
	min-height: 40px;
	box-sizing: border-box;
	padding: 8px 12px !important;
	border-radius: 4px;
	border: 1px solid var(--color-border, #ccc);
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #222222);
}

.inputError {
	border-color: color-mix(in srgb, #ff4d4f 75%, var(--color-main-text, #ffffff)) !important;
}

.feedbackRow {
	margin-top: 6px;
}

.feedbackBadge {
	display: inline-block;
	font-size: 12px;
	padding: 2px 8px;
	border-radius: var(--border-radius, 4px);
}

.feedbackValid {
	background-color: var(--color-main-background, #fff);
	border: 1px solid #22c55e;
	color: var(--color-main-text, #222);
}

.feedbackWarning {
	background-color: var(--color-main-background, #fff);
	border: 1px solid var(--color-warning, #e9a82d);
	color: var(--color-text-maxcontrast, #555);
}

.feedbackError {
	background-color: color-mix(in srgb, #ff4d4f 14%, var(--color-main-background, #ffffff));
	border: 1px solid color-mix(in srgb, #ff4d4f 75%, var(--color-main-text, #ffffff));
	color: #ff7b7b;
	color: color-mix(in srgb, #ff4d4f 68%, var(--color-main-text, #ffffff));
	font-weight: 600;
}

.footerBar {
	display: flex;
	flex-wrap: wrap;
	align-items: center;
	justify-content: space-between;
	gap: 12px;
	margin-top: 8px;
}

.totalDaysPill {
	font-size: 13px;
	padding: 4px 12px;
	border-radius: var(--border-radius-pill, 16px);
	background-color: var(--color-main-background, #fff);
	border: 1px solid var(--color-border, #ccc);
}
</style>
