/**
 * This file contains the useCalendarState composable, which is used to handle the calendar state for the app.
 */

import { ref, computed, watch } from 'vue'
import { getWeeksForMonth, formatShortDate, formatLongDate, addDays, isHoliday } from '../utils/dateUtils'
import { daysOfWeek, monthNames } from '../constants/activities'

/**
 * This function handles the calendar state for app.
 * It provides functions to get the weeks for a month, format dates, add days, check for holidays, 
 * and handle month, year, and week changes.
 * @returns An object containing the calendar state and functions to handle calendar events.
 */
export function useCalendarState() {
    const currentMonth = ref(new Date().getMonth()) // current month is a ref to the current month (0-11)
    const currentYear = ref(new Date().getFullYear()) // current year is a ref to the current year
    const currentWeekIndex = ref(0) // current week index is a ref to the current week index

    const weekOptions = computed(() => getWeeksForMonth(currentYear.value, currentMonth.value)) // weekOptions is a computed property that returns the weeks for the current month

    const safeSelectedWeekIndex = computed(() => { // make sure that the week index is always within the range of the week options
        if (weekOptions.value.length === 0) return 0 // if there are no weeks for the current month, return 0
        return Math.min(Math.max(currentWeekIndex.value, 0), weekOptions.value.length - 1) // return the minimum of the current week index, 0, and the length of the week options minus 1
    })

    const selectedWeek = computed(() => weekOptions.value[safeSelectedWeekIndex.value] ?? null) // selectedWeek is a computed property that returns the week object for the current week index

    const calendarDays = computed(() => { // calendarDays is a computed property that returns an array of week day objects for the current month (a month in a year can have 4, 5, 6 weeks, depending on the month and year - this is adapted to the timekeeping document week/month logic)
        if (!selectedWeek.value) { // if there is no selected week, return an array of week day objects with empty date labels
            return daysOfWeek.map((dayName) => ({
                key: dayName,
                name: dayName,
                dateLabel: '',
                fullDateLabel: '',
                isCurrentMonth: true,
                isHoliday: false,
                isValid: true
            }))
        }

        return daysOfWeek.map((dayName, index) => { // map through the days of the week and return an array of week day objects
            const date = addDays(selectedWeek.value!.start, index) // add the index to the start date of the week to get the date for the current day
            const isCurrent = date.getMonth() === currentMonth.value // check if the current day is in the current month
            const holiday = isHoliday(date) // check if the current day is a holiday

            return {
                key: dayName,
                name: dayName,
                dateLabel: formatShortDate(date),
                fullDateLabel: formatLongDate(date),
                isCurrentMonth: isCurrent,
                isHoliday: holiday,
                isValid: isCurrent && !holiday
            }
        })
    })

    const validDaysForCurrentWeek = computed(() => calendarDays.value.filter(d => d.isValid).map(d => d.key)) // validDaysForCurrentWeek is a computed property that returns an array of day keys for the current week (only days that are in the current month and are not holidays)

    const monthOptions = computed(() => monthNames.map((label, index) => ({ label, value: index }))) // monthOptions (computed proprety) are the months of the year mapped to an index

    const yearOptions = computed(() => { // yearOptions (computed proprety) are the years to display in the year dropdown
        const currentYearNum = new Date().getFullYear() // get current year using local time
        const baseYear = currentYear.value || currentYearNum // get base year for the range of years to display (5 years: 2 before, 2 after)
        const years = new Set<number>() // create a set to store the years to ensure uniqueness of the years
        for (let year = baseYear - 2; year <= baseYear + 2; year++) {
            years.add(year) // add 5 years to the set (base year - 2 to base year + 2)
        }
        years.add(currentYearNum) // add current year to the set if not already present
        years.add(currentYear.value) // add current year to the set if not already present
        return Array.from(years).sort((left, right) => left - right) // return the years in ascending order
    })

    /**
     * Handles the change of the month in the calendar.
     * @param event The event that triggered the change of the month.
     */
    function handleMonthChange(event: Event) {
        const target = event.target as HTMLSelectElement | null // get the target element of the event
        const nextMonth = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
        if (!Number.isNaN(nextMonth)) { // check if the converted value is a number
            currentMonth.value = nextMonth // update the current month
            currentWeekIndex.value = 0 // reset the current week index
        }
    }

    /**
     * Handles the change of the year in the calendar.
     * @param event The event that triggered the change of the year.
     */
    function handleYearChange(event: Event) {
        const target = event.target as HTMLSelectElement | null // get the target element of the event
        const nextYear = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
        if (!Number.isNaN(nextYear)) { // check if the converted value is a number
            currentYear.value = nextYear // update the current year
            currentWeekIndex.value = 0 // reset the current week index
        }
    }

    /**
     * Handles the change of the week in the calendar.
     * @param event The event that triggered the change of the week.
     */
    function handleWeekChange(event: Event) {
        const target = event.target as HTMLSelectElement | null // get the target element of the event
        const nextWeekIndex = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
        if (!Number.isNaN(nextWeekIndex)) { // check if the converted value is a number
            currentWeekIndex.value = nextWeekIndex // update the current week index
        }
    }

    /**
     * Shifts the week in the calendar by the given direction.
     * @param direction The direction to shift the week (1 for next week, -1 for previous week).
     */
    function shiftWeek(direction: number) {
        if (weekOptions.value.length === 0) // if there are no weeks for the current month
            return
        const nextIndex = Math.min( // make sure we don't go out of bounds
            Math.max(safeSelectedWeekIndex.value + direction, 0), // get the next week index but make sure it's not less than 0
            weekOptions.value.length - 1 // get the next week index but make sure it's not more than the number of weeks minus 1
        )
        if (nextIndex !== safeSelectedWeekIndex.value) { // if the next index is different from the current index
            currentWeekIndex.value = nextIndex // update the current week index
        }
    }

    // making sure week index stays within bounds whenever the number of weeks changes
    watch(weekOptions, (weeks) => {
        if (weeks.length === 0) return // if there are no weeks, return
        if (currentWeekIndex.value > weeks.length - 1) { // if the current week index is greater than the number of weeks minus 1
            currentWeekIndex.value = weeks.length - 1 // update the current week index to be the last week index
        }
    })

    // return the values to be used in the template of the component
    return {
        currentMonth,
        currentYear,
        currentWeekIndex,
        weekOptions,
        safeSelectedWeekIndex,
        selectedWeek,
        calendarDays,
        validDaysForCurrentWeek,
        monthOptions,
        yearOptions,
        handleMonthChange,
        handleYearChange,
        handleWeekChange,
        shiftWeek
    }
}
