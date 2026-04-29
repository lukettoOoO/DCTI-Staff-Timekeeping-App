<script setup lang="ts">
import { generateUrl } from '@nextcloud/router';
import { ref } from 'vue'

const props = defineProps({
    user: {
        type: String,
        default: ''
    }
})

async function downloadAnnex() {
    const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/annex')
    window.location.href = downloadUrl
}

async function downloadMonthlyTimesheet() {

}
</script>

<template>
    <div :class="$style.downloadContainer">
        <div :class="$style.header">
            <div>
                <h2>Generate & Download Documents</h2>
                <p>User: <strong>{{ props.user }}</strong></p>
                <p style="color: #888; font-size: 13px; max-width: 600px; margin-top: 4px;">
                    ⓘ <strong>Info:</strong> Download your generated Excel files below. The data is pulled directly from your saved Timetable.
                </p>
            </div>
        </div>

        <div :class="$style.cardsWrapper">
            <div :class="$style.docCard">
                <div class="icon-file" :class="$style.docIcon"></div>
                <h3>Timesheet Annex</h3>
                <p>Generates the annex with a breakdown of activities by time intervals and days.</p>
                <button class="button primary" @click="downloadAnnex">Download Excel</button>
            </div>
            <div :class="$style.docCard">
                <div class="icon-calendar-dark" :class="$style.docIcon"></div>
                <h3>Monthly Timesheet</h3>
                <p>Generates the monthly timesheet with a breakdown of activities by time intervals and days.</p>
                <button class="button primary" @click="downloadMonthlyTimesheet">Download Excel</button>
            </div>
        </div>
    </div>
</template>

<style module>
.downloadContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

.header {
    margin-bottom: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.cardsWrapper {
    display: flex;
    gap: 24px;
    flex-wrap: wrap;
    margin-top: 24px;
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