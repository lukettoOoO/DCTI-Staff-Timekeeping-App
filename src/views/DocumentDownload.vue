<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { generateUrl } from '@nextcloud/router';
import DocumentSettings from '../components/DocumentSettings.vue'
import LeaveAndHolidays from '../components/LeaveAndHolidays.vue'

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

        <DocumentSettings 
            v-model:documentUserName="documentUserName"
            v-model:selectedRank="selectedRank"
            v-model:customRank="customRank"
            v-model:crtNumber="crtNumber"
            v-model:selectedMonth="selectedMonth"
            v-model:selectedYear="selectedYear"
            :rankOptions="rankOptions"
            :monthOptions="monthOptions"
            :yearOptions="yearOptions"
        />

        <LeaveAndHolidays 
            v-model:catholicEasterDate="catholicEasterDate"
            v-model:orthodoxEasterDate="orthodoxEasterDate"
            v-model:leavePeriods="leavePeriods"
        />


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



</style>