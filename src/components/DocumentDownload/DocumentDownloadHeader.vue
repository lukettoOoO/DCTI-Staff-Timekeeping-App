<script setup lang="ts">
const props = defineProps<{
    user: string
}>()

const emit = defineEmits(['navigateBack'])
</script>

<template>
    <div :class="$style.header">
        <div>
            <h2>Generate & Download Documents</h2>
            <p>User: <strong>{{ props.user }}</strong></p>
            <p style="color: #888; font-size: 13px; max-width: 600px; margin-top: 4px;">
                ⓘ <strong>Info:</strong> Download your generated Excel files below. The data is pulled directly from your saved Timetable.
            </p>
        </div>
        <button class="button secondary" @click="emit('navigateBack')" style="font-weight: bold; white-space: nowrap;" >
            &larr; Back: Timetable View
        </button>
    </div>
</template>

<style module>
.header {
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
</style>
