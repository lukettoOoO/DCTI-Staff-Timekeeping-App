<!--
This is the DocumentObservations component. It is used to manage custom observations for the document.
-->
<script setup lang="ts">
import { computed } from 'vue'

// props received from the parent view component
const props = defineProps<{
	observations: string[] // list of custom observations
}>()

// emits for two-way bindings (v-model)
const emit = defineEmits(['update:observations'])

// two-way computed property for the observations array
const internalObservations = computed({
	get: () => props.observations,
	set: (val) => emit('update:observations', val),
})

/**
 * Adds a new empty observation string to the list.
 */
function addObservation(): void {
	const updated = [...internalObservations.value, '']
	internalObservations.value = updated
}

/**
 * Removes the observation at the specified index.
 * @param index - Index of the observation to remove.
 */
function removeObservation(index: number): void {
	const updated = [...internalObservations.value]
	updated.splice(index, 1)
	internalObservations.value = updated
}

/**
 * Updates the observation value at the given index.
 * @param index - Observation row index.
 * @param event - DOM input event from the text field.
 */
function updateObservation(index: number, event: Event): void {
	const target = event.target as HTMLInputElement
	const updated = [...internalObservations.value]
	updated[index] = target.value
	internalObservations.value = updated
}
</script>

<template>
	<!-- container for the custom observations section -->
	<div :class="$style.observationsSection">
		<!-- section title -->
		<h3 style="margin-top: 0;">
			Custom observations
		</h3>
		<!-- helper explanation -->
		<p :class="$style.helperText">
			Add any custom observations you want to appear at the bottom of the annex (e.g., details about delegations).
		</p>

		<!-- loop through each custom observation -->
		<div v-for="(_obs, index) in internalObservations" :key="index" :class="$style.observationItem">
			<!-- input field for the observation content -->
			<input
				type="text"
				:value="internalObservations[index]"
				placeholder="Write observation here..."
				@input="updateObservation(index, $event)">
			<!-- delete button for the current observation -->
			<button
				type="button"
				class="button error"
				title="Delete row"
				@click="removeObservation(index)">
				✖
			</button>
		</div>

		<!-- button to add a new observation -->
		<button
			type="button"
			class="button"
			style="margin-top: 8px;"
			@click="addObservation">
			&plus; Add Observation
		</button>
	</div>
</template>

<style module>
/* wrapper style for the custom observations section card (theme-adaptive Light & Dark) */
.observationsSection {
	background-color: var(--color-background-dark, #f5f5f5);
	border: 1px solid var(--color-border, #ccc);
	border-radius: var(--border-radius-large, 8px);
	padding: 24px;
	margin-bottom: 24px;
	color: var(--color-main-text, #222);
}

/* helper text styling */
.helperText {
	color: var(--color-text-maxcontrast, #555);
	font-size: 13px;
	margin-bottom: 16px;
}

/* flex container for the input and the delete button */
.observationItem {
	display: flex;
	gap: 8px;
	margin-bottom: 12px;
	align-items: center;
}

/* styling for the text input field */
.observationItem input {
	flex: 1;
	padding: 10px;
	border-radius: 4px;
	border: 1px solid var(--color-border, #ccc);
	background: var(--color-main-background, #ffffff);
	color: var(--color-main-text, #222222);
	font-size: 14px;
}
</style>
