<script setup lang="ts">
import { generateUrl } from '@nextcloud/router';
import { ref, computed, watch } from 'vue'

const props = defineProps({
    user: {
        type: String,
        default: ''
    },
    month: {
        type: Number,
        default: () => new Date().getMonth()
    },
    year: {
        type: Number,
        default: () => new Date().getFullYear()
    }
})

const emit = defineEmits(['goToView'])

const selectedMonth = ref(props.month)
const selectedYear = ref(props.year)

const documentUserName = ref(props.user)

const rankOptions = [
    { label: 'Assistant Professor (asistent universitar)', value: 'asistent universitar' },
    { label: 'Lecturer (șef de lucrări)', value: 'șef de lucrări' },
    { label: 'Associate Professor (conferențiar universitar)', value: 'conferențiar universitar' },
    { label: 'Professor (profesor universitar)', value: 'profesor universitar' },
    { label: 'Other... (Altul...)', value: 'other' }
]
const selectedRank = ref('asistent universitar')
const customRank = ref('')
const finalRank = computed(() => selectedRank.value === 'other' ? customRank.value : selectedRank.value)

const crtNumber = ref('1')

// New Dynamic Holiday variables
const orthodoxEasterDate = ref('')
const catholicEasterDate = ref('')

// Initialize standard dates once year loads
watch(selectedYear, (newYear) => {
    // Defaults targeted for reference (can be adjusted dynamically by the user)
    orthodoxEasterDate.value = `${newYear}-04-12` 
    catholicEasterDate.value = `${newYear}-04-05`
}, { immediate: true })

watch(() => props.user, (newVal) => {
    if (!documentUserName.value) {
        documentUserName.value = newVal
    }
}, { immediate: true })

watch(() => props.month, (newVal) => {
    selectedMonth.value = newVal
})

watch(() => props.year, (newVal) => {
    selectedYear.value = newVal
})

const monthNames = [
    'January', 'February', 'March', 'April', 'May', 'June',
    'July', 'August', 'September', 'October', 'November', 'December'
]

const monthOptions = computed(() => monthNames.map((label, index) => ({ label, value: index })))

const yearOptions = computed(() => {
    const currentYearNum = new Date().getFullYear()
    const baseYear = selectedYear.value || currentYearNum
    const years = new Set<number>()

    for (let year = baseYear - 5; year <= baseYear + 5; year++) {
        years.add(year)
    }

    years.add(currentYearNum)
    years.add(selectedYear.value)

    return Array.from(years).sort((left, right) => left - right)
})


const observations = ref<string[]>([])
// New Leave Intervals definition
const leavePeriods = ref([{ start: '', end: '' }])

function addObservation() {
    observations.value.push('')
}

function removeObservation(index: number) {
    observations.value.splice(index, 1)
}

function addLeavePeriod() {
    leavePeriods.value.push({ start: '', end: '' })
}

function removeLeavePeriod(index: number) {
    leavePeriods.value.splice(index, 1)
}


// function to handle annex download, sending the observations as query parameters if they exist
// it generates a URL like: /apps/dctistafftimekeepingapp/download/annex?observations=["obs1","obs2"]
// the backend (DocumentDataService) can then parse the observations from the query parameters and include them in the generated document
async function downloadAnnex() {
    // filter out empty observations
    const params = new URLSearchParams()
    params.append('month', String(selectedMonth.value + 1))
    params.append('year', String(selectedYear.value))
    params.append('userName', documentUserName.value)
    params.append('academicRank', finalRank.value)
    params.append('crtNumber', crtNumber.value)

    const validObs = observations.value.filter(obs => obs.trim() !== '')
    if(validObs.length > 0) {
        params.append('observations', JSON.stringify(validObs))
    }

    const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/annex') + '?' + params.toString()
    // trigger the download by navigating to the generated URL
    window.location.href = downloadUrl
}

async function downloadMonthlyTimesheet() {
    const params = new URLSearchParams()
    params.append('month', String(selectedMonth.value + 1))
    params.append('year', String(selectedYear.value))
    params.append('userName', documentUserName.value)
    params.append('academicRank', finalRank.value)
    params.append('crtNumber', crtNumber.value)

    if (orthodoxEasterDate.value) params.append('orthodoxEaster', orthodoxEasterDate.value)
    if (catholicEasterDate.value) params.append('catholicEaster', catholicEasterDate.value)

    const validLeaves = leavePeriods.value.filter(l => l.start !== '' && l.end !== '')
    if(validLeaves.length > 0) {
        params.append('leaves', JSON.stringify(validLeaves))
    }

    const validObs = observations.value.filter(obs => obs.trim() !== '')
    if(validObs.length > 0) {
        params.append('observations', JSON.stringify(validObs))
    }

    const downloadUrl = generateUrl('/apps/dctistafftimekeepingapp/download/monthly-timesheet') + '?' + params.toString()
    
    window.location.href = downloadUrl;
}

function navigateToView() {
    emit("goToView")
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
            <button class="button secondary" @click="navigateToView" style="font-weight: bold; white-space: nowrap;" >
                &larr; Back: Timetable View
            </button>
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
                <p>Generates the monthly timesheet with a breakdown of activities by time intervals and days. Also attaches a Holiday & Leaves overview sheet.</p>
                <button class="button primary" @click="downloadMonthlyTimesheet">Download Excel</button>
            </div>
        </div>

        <div :class="$style.settingsSection">
            <h3 style="margin-top: 0;">Document Settings</h3>
             <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
                    You can change the name, month, or year associated with the generated document.
             </p>
            <div :class="$style.settingsFlex">
                <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                    <label :class="$style.periodLabel">Name on Document</label>
                    <input type="text" :class="$style.periodInput" v-model="documentUserName" />
                </div>
                <div :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                    <label :class="$style.periodLabel">Academic Rank</label>
                    <select :class="$style.periodInput" v-model="selectedRank">
                        <option v-for="option in rankOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </option>
                    </select>
                </div>
                <div v-if="selectedRank === 'other'" :class="$style.periodGroup" style="flex: 2; min-width: 250px;">
                    <label :class="$style.periodLabel">Custom Rank</label>
                    <input type="text" :class="$style.periodInput" v-model="customRank" placeholder="e.g. Cercetător științific..." />
                </div>
                <div :class="$style.periodGroup" style="flex: 1; min-width: 100px;">
                    <label :class="$style.periodLabel">Nr. Crt.</label>
                    <input type="text" :class="$style.periodInput" v-model="crtNumber" />
                </div>
                <div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
                    <label :class="$style.periodLabel">Month</label>
                    <select :class="$style.periodInput" v-model="selectedMonth">
                        <option v-for="option in monthOptions" :key="option.value" :value="option.value">
                            {{ option.label }}
                        </option>
                    </select>
                </div>
                <div :class="$style.periodGroup" style="flex: 1; min-width: 150px;">
                    <label :class="$style.periodLabel">Year</label>
                    <select :class="$style.periodInput" v-model="selectedYear">
                        <option v-for="year in yearOptions" :key="year" :value="year">
                            {{ year }}
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <div :class="$style.settingsSection">
            <h3 style="margin-top: 0;">Leave Periods & Holidays</h3>
            <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
                Set dynamic holidays like Easter, and define your leave periods. Working days will be calculated automatically.
            </p>

            <div :class="$style.settingsFlex">
                <div :class="$style.periodGroup" style="flex: 1; min-width: 200px;">
                    <label :class="$style.periodLabel">Catholic Easter Date</label>
                    <input type="date" :class="$style.periodInput" v-model="catholicEasterDate" />
                </div>
                <div :class="$style.periodGroup" style="flex: 1; min-width: 200px;">
                    <label :class="$style.periodLabel">Orthodox Easter Date</label>
                    <input type="date" :class="$style.periodInput" v-model="orthodoxEasterDate" />
                </div>
            </div>

            <h4 style="margin-top: 24px; margin-bottom: 12px; color: #fff;">Leave Periods</h4>
            <div v-for="(leave, index) in leavePeriods" :key="index" :class="$style.leaveItem">
                <input type="date" v-model="leave.start" :class="$style.periodInput" />
                <span style="color: white; margin: 0 8px;">to</span>
                <input type="date" v-model="leave.end" :class="$style.periodInput" />
                <button class="button error" @click="removeLeavePeriod(index)" style="margin-left: 12px;" title="Delete row">✖</button>
            </div>
            
            <button class="button" @click="addLeavePeriod" style="margin-top: 8px;">
                &plus; Add Leave Period
            </button>
        </div>


        <div :class="$style.observationsSection">
            <h3 style="margin-top: 0;">Custom observations</h3>
            <p style="color: #a1a1a1; font-size: 13px; margin-bottom: 16px;">
                Add any custom observations you want to appear at the bottom of the annex (e.g., details about delegations). 
            </p>

            <div v-for="(obs, index) in observations" :key="index" :class="$style.observationItem">
                <input 
                    type="text" 
                    v-model="observations[index]" 
                    placeholder="Write observation here..." 
                />
                <button class="button error" @click="removeObservation(index)" title="Delete row">✖</button>
            </div>
            
            <button class="button" @click="addObservation" style="margin-top: 8px;">
                &plus; Add Observation
            </button>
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

.settingsSection {
    background-color: var(--color-background-dark, #27272e);
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    padding: 24px;
    margin-bottom: 24px;
}

.settingsFlex {
    display: flex;
    flex-wrap: wrap;
    gap: 24px;
}

.periodGroup {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.periodLabel {
    font-weight: bold;
    color: var(--color-main-text, #fff);
}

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
    font-size: 14px;

    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.periodLabel {
    font-weight: bold;
    color: var(--color-main-text, #fff);
}

.periodSelect {
    padding: 10px;
    border-radius: 4px;
    border: 1px solid var(--color-border, #444);
    background: var(--color-main-background, #181822);
    color: var(--color-main-text, #fff);
}

.leaveItem {
    display: flex;
    align-items: center;
    margin-bottom: 12px;
}

</style>