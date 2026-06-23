<template>
    <div :class="$style.formContainer">
        <br></br>
        <h2 style="margin: 0 0 12px 0;">Upload a timetable .xlsx file</h2>
        
        <div style="margin-bottom: 12px;">
            <button type="button" class="button" @click="$emit('showInfo')" title="Timetable Format Info" style="padding: 4px 10px; font-weight: bold; font-size: 14px;">
                See ideal timetable format
            </button>
        </div>
        <p>Please select an Excel file to extract the timetable data.</p>
        
        <form method="post" enctype="multipart/form-data" @submit.prevent="submitForm" :class="$style.form">
            <div :class="$style.inputGroup">
                <label for="file"><strong>File:</strong></label>
                <input id="file" name="file" type="file" accept=".xlsx" ref="fileInput" />
            </div>
            <button type="submit" class="button primary">Upload</button>
        </form>
        
        <div v-if="uploadStatus" :class="$style.status">
            <p>{{ uploadStatus }}</p>
        </div>
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { calculateDuration } from '../../utils/activityUtils'

const emit = defineEmits(['uploadComplete', 'showInfo'])

const fileInput = ref<HTMLInputElement | null>(null)
const uploadStatus = ref('')

function hasResponseData(error: any): error is { response: { data: { error: string } } } {
    return error && error.response && error.response.data && error.response.data.error
}

async function submitForm() {
    if (!fileInput.value?.files || fileInput.value.files.length === 0) {
        uploadStatus.value = "Please select a file first."
        return
    }

    const file = fileInput.value.files[0]
    const formData = new FormData()
    formData.append('file', file!)

    try {
        uploadStatus.value = "Uploading... (this may take a few moments)"
        const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
            headers: {
                'Content-Type': 'multipart/form-data'
            }
        })

        const rawData = response.data?.data || response.data || {}
        const extractedData = rawData.courses || []
        const user = response.data.user || ''

        const mappedCourses = extractedData.map((course: any) => {
            let start = '08:00'
            let end = '10:00'
            if(course.time && course.time.includes('-')) {
                const parts = course.time.split('-')
                start = parts[0].trim()
                end = parts[1].trim()
            }

            if(!start.includes(':')) {
                start = start.padStart(2, '0') + ':00'
            }
            if(!end.includes(':')) {
                end = end.padStart(2, '0') + ':00'
            }

            const lowerType = (course.type || '').toLowerCase().trim()
            let mappedType = 'Curs'

            if (lowerType === 'c' || lowerType.includes('curs')) {
                mappedType = 'Curs'
            } else if (lowerType === 's' || lowerType.includes('seminar') || lowerType.includes('sem')) {
                mappedType = 'Seminar'
            } else if (lowerType === 'l' || lowerType.includes('laborator') || lowerType.includes('lab')) {
                mappedType = 'Laborator'
            } else if (lowerType === 'p' || lowerType.includes('proiect') || lowerType.includes('pr')) {
                mappedType = 'Proiect'
            }

            return {
                ...course,
                type: mappedType,
                start_time: start,
                end_time: end,
                duration_hours: calculateDuration(start, end)
            }
        })

        uploadStatus.value = "File uploaded successfully!"
        emit('uploadComplete', { courses: mappedCourses, user })

    } catch (error: unknown) {
        if (hasResponseData(error)) {
            uploadStatus.value = error.response.data.error
            console.error("Server Error Message:", error.response.data.error)
        } else {
            uploadStatus.value = "Error occurred while uploading (check if file uses the correct format)."
            console.error("Upload Error:", error)
        }
    }
}
</script>

<style module>
.formContainer {
    margin-bottom: 24px;
}

.form {
    display: flex;
    flex-direction: column;
    gap: 16px;
    max-width: 400px;
}

.inputGroup {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.inputGroup input {
    padding: 8px;
    border: 1px solid var(--color-border, #ccc);
    border-radius: var(--border-radius-large, 8px);
    background-color: var(--color-main-background, #fff);
    color: var(--color-main-text, #333);
}

.status {
    margin-top: 16px;
    padding: 12px;
    border-radius: 4px;
    background-color: #2e2e2e;
    color: rgb(255, 255, 255);
}
</style>
