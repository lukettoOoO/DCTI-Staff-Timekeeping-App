import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import type { Course } from '../utils/courseUtils'

export async function fetchActivities() {
    const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities'))
    return response.data
}

export async function saveActivity(payload: any) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload)
    return response.data
}

export async function saveActivitiesBulk(courses: Course[]) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses })
    return response.data
}

export async function deleteActivityRequest(id: number | string, scope: 'current' | 'all' = 'current') {
    const response = await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${id}&scope=${scope}`))
    return response.data
}

export async function deleteAllActivitiesRequest() {
    const response = await axios.delete(generateUrl('/apps/dctistafftimekeepingapp/activities/delete-all'))
    return response.data
}

export async function uploadExcelFile(formData: FormData) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
        headers: {
            'Content-Type': 'multipart/form-data'
        }
    })
    return response.data
}
