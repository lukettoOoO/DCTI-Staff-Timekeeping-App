<template>
    <div v-if="show" :class="$style.modalOverlay">
        <div :class="$style.modalContent">
            <h3>{{ courseToDelete ? 'Delete Scope' : 'Apply Edit Scope' }}</h3>
            <p style="margin-top: 0; color: #888; line-height: 1.5;">
                Choose whether this change should apply only to the current week or to all weeks.
                This scope choice is captured now and will drive the week-specific behavior in the next step.
            </p>

            <div :class="$style.scopeChoices">
                <button class="button primary" :disabled="isSaving" @click="$emit('confirm', 'current')">
                    {{ isSaving ? 'Applying...' : 'Apply to current week only' }}
                </button>
                <button :class="courseToDelete ? 'button error' : 'button'" :disabled="isSaving" @click="$emit('confirm', 'all')">
                    {{ isSaving ? 'Applying...' : 'Apply to all weeks' }}
                </button>
            </div>

            <div :class="$style.modalActions">
                <button class="button" :disabled="isSaving" @click="$emit('cancel')">Back</button>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
const props = defineProps<{
    show: boolean,
    courseToDelete: boolean,
    isSaving?: boolean
}>()

const emit = defineEmits(['confirm', 'cancel'])
</script>

<style module>
.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 400px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
}

.scopeChoices {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin: 18px 0 8px;
}

.scopeChoices button {
    flex: 1;
    min-width: 180px;
}

.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}
</style>
