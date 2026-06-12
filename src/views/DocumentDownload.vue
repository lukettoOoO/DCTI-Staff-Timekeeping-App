<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue'
import { generateUrl } from '@nextcloud/router';
import DocumentSettings from '../components/DocumentDownload/DocumentSettings.vue'
import LeaveAndHolidays from '../components/DocumentDownload/LeaveAndHolidays.vue'
import DocumentDownloadHeader from '../components/DocumentDownload/DocumentDownloadHeader.vue'
import DocumentDownloadCards from '../components/DocumentDownload/DocumentDownloadCards.vue'
import DocumentObservations from '../components/DocumentDownload/DocumentObservations.vue'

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
        <DocumentDownloadHeader :user="props.user" @navigateBack="navigateToView" />

        <DocumentDownloadCards 
            @downloadAnnex="downloadAnnex" 
            @downloadMonthlyTimesheet="downloadMonthlyTimesheet" 
        />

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


        <DocumentObservations v-model:observations="observations" />
    </div>
</template>

<style module>
.downloadContainer {
    padding: 24px;
    max-width: 1400px;
    margin: 0 auto;
}

</style>