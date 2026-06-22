/**
 * This is the frontend API layer for the Nextcloud DCTI Staff Timekeeping App. 
 * All frontend API calls go through here. 
 * This file contains functions that make HTTP requests to the Nextcloud API to fetch, save, and delete activities.
 */

import axios from '@nextcloud/axios' // axios is an HTTP client that makes HTTP requests to the server; it is used to send HTTP requests to the Nextcloud API
import { generateUrl } from '@nextcloud/router' // generateUrl is a function that generates the correct URL for the Nextcloud API; it is used to generate the correct URL for the Nextcloud API
import type { Course } from '../utils/courseUtils' // Course is an interface that represents a course; it is used to define the structure of a course object

export async function fetchActivities() {
    const response = await axios.get(generateUrl('/apps/dctistafftimekeepingapp/activities')) // sends a GET request to the Nextcloud API to fetch all activities for the logged in user
    return response.data // returns the data from the response (array of activities)
}

export async function saveActivity(payload: any) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save'), payload) // sends a POST request to the Nextcloud API to save an activity
    return response.data // returns the data from the response (a single-activity object)
}

export async function saveActivitiesBulk(courses: Course[]) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/activities/save-bulk'), { courses }) // sends a POST request to the Nextcloud API to save multiple activities
    return response.data // returns the data from the response (array of saved activities)
}

export async function deleteActivityRequest(id: number | string, scope: 'current' | 'all' = 'current') {
    const response = await axios.delete(generateUrl(`/apps/dctistafftimekeepingapp/activities/delete?id=${id}&scope=${scope}`))
    return response.data // returns the data from the response (success or failure messages)
}

export async function deleteAllActivitiesRequest() {
    const response = await axios.delete(generateUrl('/apps/dctistafftimekeepingapp/activities/delete-all')) // sends a DELETE request to the Nextcloud API to delete all activities
    return response.data // returns the data from the response (success or failure messages)
}

export async function uploadExcelFile(formData: FormData) {
    const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, { // sends a POST request to the Nextcloud API to upload an Excel file; headers are set to 'multipart/form-data' to indicate that the request body contains binary data (the Excel file)
        headers: {
            'Content-Type': 'multipart/form-data' // this is required for the backend to correctly parse the uploaded file
        }
    })
    return response.data // returns the data from the response (returns the parsed data from the excel file)
}
