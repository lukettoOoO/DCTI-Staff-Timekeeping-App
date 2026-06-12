<script setup lang="ts">
const emit = defineEmits(['downloadAnnex', 'downloadMonthlyTimesheet'])
</script>

<template>
    <div :class="$style.cardsWrapper">
        <div :class="$style.docCard">
            <div class="icon-file" :class="$style.docIcon"></div>
            <h3>Timesheet Annex</h3>
            <p>Generates the annex with a breakdown of activities by time intervals and days.</p>
            <button class="button primary" @click="emit('downloadAnnex')">Download Excel</button>
        </div>
        <div :class="$style.docCard">
            <div class="icon-calendar-dark" :class="$style.docIcon"></div>
            <h3>Monthly Timesheet</h3>
            <p>Generates the monthly timesheet with a breakdown of activities by time intervals and days. Also attaches a Holiday & Leaves overview sheet.</p>
            <button class="button primary" @click="emit('downloadMonthlyTimesheet')">Download Excel</button>
        </div>
    </div>
</template>

<style module>
.cardsWrapper {
    display: flex;
    gap: 24px;
    flex-wrap: wrap;
    margin-bottom: 24px;
}

.docCard {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    flex: 1;
    min-width: 300px;
    max-width: 400px;
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    gap: 12px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.05);
}

.docIcon {
    width: 44px;
    height: 44px;
    background-size: 32px;
    background-repeat: no-repeat;
    background-position: left center;
    opacity: 0.7;
    margin-bottom: 8px;
}

.docCard h3 {
    margin: 0;
    font-size: 18px;
    color: var(--color-main-text, #fff);
}

.docCard p {
    color: #a1a1a1;
    font-size: 14px;
    line-height: 1.4;
    flex-grow: 1;
}
</style>
