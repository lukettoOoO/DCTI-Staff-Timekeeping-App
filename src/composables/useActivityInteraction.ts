/**
 * Composable for handling user interactions with activities in the timetable view, 
 * including dragging, resizing, deleting, and editing.
 */
import { ref } from 'vue'
import type { Course } from '../utils/activityUtils'


// options for useActivityInteraction composable
interface UseActivityInteractionOptions {
    checkOverlap: (day: string, startHour: number, endHour: number, excludeCourse: Course | null) => boolean
    triggerEditScope: (course: Course) => void
}

/**
 * This composable handles the dragging, dropping, and resizing logic for activity cards on the calendar.
 * It also handles the click event on the calendar grid to open the edit modal for an activity.
 * 
 * @param options - An object containing the callback functions for overlap checking and scope selection.
 * @returns An object containing the reactive states and event handlers for activity interaction.
 */
export function useActivityInteraction({ checkOverlap, triggerEditScope }: UseActivityInteractionOptions) {
    const draggedCourse = ref<Course | null>(null) // the activity card that is currently being dragged.
    const isResizing = ref(false) // boolean flag that indicates whether an activity card is currently being resized.
    const resizingCourse = ref<Course | null>(null) // the activity card that is currently being resized.
    const startY = ref(0) // the starting y-coordinate of the mouse when dragging or resizing an activity card.
    const initialDuration = ref(0) // the initial duration of the activity card that is being resized.
    const resizeDirection = ref<'top' | 'bottom'>('bottom') // the direction of the resize operation, either 'top' or 'bottom'.
    const initialStartTimeHour = ref(0) // the initial start time hour of the activity card that is being resized.
    const wasResized = ref(false) // boolean flag that indicates whether an activity card has been resized, used to prevent the edit modal from opening immediately after a resize operation.
    const hoveredCell = ref<string | null>(null) // the identifier of the calendar cell that is currently being hovered over.

    /**
     * Handler for the start of a drag operation.
     * 
     * @param event - The drag event.
     * @param course - The activity card being dragged.
     */
    function onDragStart(event: DragEvent, course: Course) {
        draggedCourse.value = course // set the currently dragged activity
        if (event.dataTransfer) {
            event.dataTransfer.effectAllowed = 'move' // set the cursor to 'move'
        }
    }

    /**
     * Handler for the drop event on a calendar cell.
     * 
     * @param event - The drop event.
     * @param newDay - The key of the day where the activity is dropped.
     * @param newTime - The time where the activity is dropped.
     */
    async function onDrop(event: DragEvent, newDay: string, newTime: string) {
        if (!draggedCourse.value) {
            return // return if there is no dragged activity
        }

        const course = draggedCourse.value // get the dragged activity
        const startHourNum = parseInt(newTime.split(':')[0] || '0', 10) // get the start hour of the activity
        let duration = course.duration_hours || 1 // get the duration of the activity
        let endHourNum = startHourNum + duration // calculate the end hour of the activity

        // make sure the activity is not dragged of the grid
        if (endHourNum > 22) {
            endHourNum = 22
            duration = endHourNum - startHourNum
        }

        // check for overlaps with other activities
        if (checkOverlap(newDay, startHourNum, endHourNum, course)) {
            alert('Cannot move here. The activity overlaps with an existing one.')
            draggedCourse.value = null
            return
        }

        // update activity
        course.day = newDay
        course.start_time = newTime
        course.end_time = endHourNum.toString().padStart(2, '0') + ':00'
        course.duration_hours = duration

        // transfer the data and trigger the edit scope modal
        triggerEditScope(course)
        draggedCourse.value = null
    }

    /**
     * Handler for the end of a drag operation.
     * Clears the dragged activity and the hovered cell.
     */
    function handleDragEnd() {
        draggedCourse.value = null // clear the dragged activity
        hoveredCell.value = null // clear the hovered cell
    }

    /**
     * Handler for the click event on an activity card.
     * @param course - The activity card that was clicked.
     * @param openEditModal - The function to open the edit modal.
     */
    function handleCourseClick(course: Course, openEditModal: (course: Course) => void) {
        if (wasResized.value) { // check if the activity was resized to not open the edit modal immediately after a resize operation
            wasResized.value = false // reset the resize flag
            return // return if the activity was resized
        }
        openEditModal(course) // open the edit modal
    }

    /**
     * Handler for the start of a resize operation.
     * @param course - The activity card that is being resized.
     * @param event - The resize event.
     * @param direction - The direction of the resize operation.
     */
    function initResize(course: Course, event: MouseEvent, direction: 'top' | 'bottom' = 'bottom') {
        isResizing.value = true // set the resize flag to true
        resizingCourse.value = course // set the resizing activity
        startY.value = event.clientY // set the starting y-coordinate
        initialDuration.value = course.duration_hours || 1 // set the initial duration
        resizeDirection.value = direction // set the resize direction
        initialStartTimeHour.value = parseInt(course.start_time.split(':')[0] || '0', 10) // set the initial start time hour

        window.addEventListener('mousemove', onMouseMove) // add the mousemove event listener to the window for the resize operation
        window.addEventListener('mouseup', onMouseUp) // add the mouseup event listener to the window for the resize operation
    }

    /**
     * Handler for the mouse move event during a resize operation.
     * Updates the duration of the resized activity based on the mouse movement.
     * @param event - The mouse move event.
     */
    function onMouseMove(event: MouseEvent) {
        if (!isResizing.value || !resizingCourse.value) {
            return // return if the activity is not being resized or the resizing activity is not set
        }

        wasResized.value = true // set the resize flag to true to prevent the edit modal from opening immediately after a resize operation

        const deltaY = event.clientY - startY.value // calculate the difference in pixels on the Y-axis
        const hoursAdded = Math.round(deltaY / 81) // convert the difference in pixels to hours (there are 81 pixels per hour)

        // if the activity card is dragged downwards, increase the duration of the activity by the hours added
        if (resizeDirection.value === 'bottom') {
            let newDuration = initialDuration.value + hoursAdded // increase the duration of the activity by the hours added
            if (newDuration < 1) newDuration = 1 // make sure the duration is at least 1 hour

            const startH = initialStartTimeHour.value
            let endH = startH + newDuration

            // make sure the end hour is not after 22:00
            if (endH > 22) {
                endH = 22
                newDuration = endH - startH
            }

            // check for overlaps with other activities, if not, update the activity
            if (!checkOverlap(resizingCourse.value.day, startH, endH, resizingCourse.value)) {
                resizingCourse.value.duration_hours = newDuration
                resizingCourse.value.end_time = endH.toString().padStart(2, '0') + ':00'
            }

        } else {
            // if the activity card is dragged upwards, decrease the duration of the activity by the hours added
            let newDuration = initialDuration.value - hoursAdded // decrease the duration of the activity by the hours added
            let newStartHour = initialStartTimeHour.value + hoursAdded // increase the start hour of the activity by the hours added

            // make sure the duration and start hour are within the valid range
            if (newDuration < 1) {
                newDuration = 1
                newStartHour = initialStartTimeHour.value + initialDuration.value - 1
            }
            if (newStartHour < 8) {
                newStartHour = 8
                newDuration = initialDuration.value + (initialStartTimeHour.value - 8)
            }

            const endH = newStartHour + newDuration

            // check for overlaps with other activities, if not, update the activity
            if (!checkOverlap(resizingCourse.value.day, newStartHour, endH, resizingCourse.value)) {
                resizingCourse.value.duration_hours = newDuration
                resizingCourse.value.start_time = newStartHour.toString().padStart(2, '0') + ':00'
            }
        }
    }

    /**
     * Handler for the end of a resize operation.
     * Clears the resizing activity and the hovered cell.
     * @param event - The mouse up event.
     */
    async function onMouseUp(event: MouseEvent) {
        if (!resizingCourse.value) return

        const course = resizingCourse.value
        isResizing.value = false

        window.removeEventListener('mousemove', onMouseMove)
        window.removeEventListener('mouseup', onMouseUp)

        // set new end time based on the start hour and duration
        const startHourNum = parseInt(course.start_time.split(':')[0] || '0', 10)
        const endHourNum = startHourNum + (course.duration_hours || 1)
        course.end_time = endHourNum.toString().padStart(2, '0') + ':00'

        triggerEditScope(course)
        resizingCourse.value = null

        // timeout to prevent click trigger immediately after mouseup
        setTimeout(() => {
            wasResized.value = false
        }, 50)
    }

    return {
        draggedCourse,
        isResizing,
        resizingCourse,
        wasResized,
        hoveredCell,
        onDragStart,
        onDrop,
        handleDragEnd,
        handleCourseClick,
        initResize
    }
}
