<!-- 
 This is the EditScopeModal component.
 It is used to select the scope of an edit or deletion operation on activities.
-->
<script setup lang="ts">
const props = defineProps<{
    show: boolean, // determines whether the modal is visible
    courseToDelete: boolean, // determines whether the modal is used for deletion or editing
    isSaving?: boolean // determines whether the modal is used for deletion or editing
}>()

const emit = defineEmits(['confirm', 'cancel']) // emits 'confirm' and 'cancel' events to the parent component
</script>

<template>
    <!-- modal overlay wrapper -->
    <div v-if="show" :class="$style.modalOverlay">
        <!-- modal dialog box container -->
        <div :class="$style.modalContent">
            <!-- modal header -->
            <h3>{{ courseToDelete ? 'Delete Scope' : 'Apply Edit Scope' }}</h3>
            <!-- modal description -->
            <p style="margin-top: 0; color: #888; line-height: 1.5;">
                Choose whether this change should apply only to the current week or to all weeks.
                This scope choice is captured now and will drive the week-specific behavior in the next step.
            </p>

            <div :class="$style.scopeChoices">
                <!-- scope action buttons -->
                <!-- primary button for current week scope -->
                <button class="button primary" :disabled="isSaving" @click="$emit('confirm', 'current')">
                    {{ isSaving ? 'Applying...' : 'Apply to current week only' }}
                </button>
                <!-- secondary button for all weeks scope -->
                <button :class="courseToDelete ? 'button error' : 'button'" :disabled="isSaving" @click="$emit('confirm', 'all')">
                    {{ isSaving ? 'Applying...' : 'Apply to all weeks' }}
                </button>
            </div>

            <!-- action button container at the bottom -->
            <div :class="$style.modalActions">
                <!-- back button to return to the previous step -->
                <button class="button" :disabled="isSaving" @click="$emit('cancel')">Back</button>
            </div>
        </div>
    </div>
</template>

<style module>
/* semi-transparent full-screen overlay */
.modalOverlay {
    position: fixed;
    top: 0; left: 0; width: 100vw; height: 100vh;
    background: rgba(0,0,0,0.5);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 1000;
}

/* modal dialog box container */
.modalContent {
    background: var(--color-main-background, #181822);
    padding: 24px;
    border-radius: 8px;
    width: 400px;
    border: 1px solid var(--color-border, #444);
    box-shadow: 0 4px 6px rgba(0,0,0,0.3);
}

/* container for the scope action buttons */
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

/* action button container at the bottom */
.modalActions {
    display: flex;
    gap: 12px;
    margin-top: 24px;
    justify-content: flex-end;
}
</style>
