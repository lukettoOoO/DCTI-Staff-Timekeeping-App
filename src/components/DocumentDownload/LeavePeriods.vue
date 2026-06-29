<!--
This is the LeavePeriods component. It handles the selection of leave periods.
-->

<script setup lang="ts">
import { computed } from 'vue'

// props received from the parent view component
const props = defineProps<{
    leavePeriods: Array<{start: string, end: string}> // list of leave periods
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

// adds a new empty leave period to the array
function addLeavePeriod() {
	const updated = [...internalLeavePeriods.value]
	updated.push({ start: '', end: '' })
	internalLeavePeriods.value = updated
}

// removes a leave period at a given index from the array
function removeLeavePeriod(index: number) {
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
			Leave Periods
		</h3>
		<!-- helper explanation -->
		<p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
			You can add official general faculty leave periods. (these are different than your own personal leave periods)
		</p>
		<!-- loop through each leave period -->
		<div v-for="(leave, index) in internalLeavePeriods" :key="index" :class="$style.leaveItem">
			<!-- leave start date input -->
			<input v-model="leave.start" type="date" :class="$style.periodInput">
			<span style="color: white; margin: 0 8px;">to</span>
			<!-- leave end date input -->
			<input v-model="leave.end" type="date" :class="$style.periodInput">
			<!-- delete button for the current leave period -->
			<button class="button error"
				style="margin-left: 12px;"
				title="Delete row"
				@click="removeLeavePeriod(index)">
				✖
			</button>
		</div>

		<!-- button to add a new leave period -->
		<button class="button" style="margin-top: 8px;" @click="addLeavePeriod">
			&plus; Add Leave Period
		</button>
	</div>
</template>

<style module>
/* wrapper style for the leave periods settings card */
.settingsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
}

/* styling for input date fields */
.periodInput {
    width: 100% !important;
    max-width: 100% !important;
    min-height: 40px;
    box-sizing: border-box;
    padding: 8px 32px 8px 12px !important;
    border-radius: 4px;
    border: 1px solid var(--color-border, #444);
    background: var(--color-main-background, #181822);
    color: var(--color-main-text, #fff);
}

/* flex container for date inputs and the delete button */
.leaveItem {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}
</style>
