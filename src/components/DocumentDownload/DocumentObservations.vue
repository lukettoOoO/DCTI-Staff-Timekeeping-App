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
    set: (val) => emit('update:observations', val)
})

// adds a new empty observation string to the array
function addObservation() {
    const updated = [...internalObservations.value, '']
    internalObservations.value = updated
}

// removes an observation at a given index from the array
function removeObservation(index: number) {
    const updated = [...internalObservations.value]
    updated.splice(index, 1)
    internalObservations.value = updated
}

// updates the value of an observation at a given index
function updateObservation(index: number, event: Event) {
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
        <h3 style="margin-top: 0;">Custom observations</h3>
        <!-- helper explanation -->
        <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
            Add any custom observations you want to appear at the bottom of the annex (e.g., details about delegations). 
        </p>

        <!-- loop through each custom observation -->
        <div v-for="(obs, index) in internalObservations" :key="index" :class="$style.observationItem">
            <!-- input field for the observation content -->
            <input 
                type="text" 
                :value="internalObservations[index]"
                @input="updateObservation(index, $event)"
                placeholder="Write observation here..." 
            />
            <!-- delete button for the current observation -->
            <button class="button error" @click="removeObservation(index)" title="Delete row">✖</button>
        </div>
        
        <!-- button to add a new observation -->
        <button class="button" @click="addObservation" style="margin-top: 8px;">
            &plus; Add Observation
        </button>
    </div>
</template>

<style module>
/* wrapper style for the custom observations section card */
.observationsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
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
    border: 1px solid var(--color-border, #444);
    background: var(--color-main-background, #181822);
    color: var(--color-main-text, #fff);
    font-size: 14px;
}
</style>
