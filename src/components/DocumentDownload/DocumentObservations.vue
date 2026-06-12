<script setup lang="ts">
import { computed } from 'vue'

const props = defineProps<{
    observations: string[]
}>()

const emit = defineEmits(['update:observations'])

const internalObservations = computed({
    get: () => props.observations,
    set: (val) => emit('update:observations', val)
})

function addObservation() {
    const updated = [...internalObservations.value, '']
    internalObservations.value = updated
}

function removeObservation(index: number) {
    const updated = [...internalObservations.value]
    updated.splice(index, 1)
    internalObservations.value = updated
}

function updateObservation(index: number, event: Event) {
    const target = event.target as HTMLInputElement
    const updated = [...internalObservations.value]
    updated[index] = target.value
    internalObservations.value = updated
}
</script>

<template>
    <div :class="$style.observationsSection">
        <h3 style="margin-top: 0;">Custom observations</h3>
        <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
            Add any custom observations you want to appear at the bottom of the annex (e.g., details about delegations). 
        </p>

        <div v-for="(obs, index) in internalObservations" :key="index" :class="$style.observationItem">
            <input 
                type="text" 
                :value="internalObservations[index]"
                @input="updateObservation(index, $event)"
                placeholder="Write observation here..." 
            />
            <button class="button error" @click="removeObservation(index)" title="Delete row">✖</button>
        </div>
        
        <button class="button" @click="addObservation" style="margin-top: 8px;">
            &plus; Add Observation
        </button>
    </div>
</template>

<style module>
.observationsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
}

.observationItem {
    display: flex;
    gap: 8px;
    margin-bottom: 12px;
    align-items: center;
}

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
