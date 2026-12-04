/**
 * This file contains the useCalendarState composable, which is used to handle the calendar state for the app.
 */

import { ref, computed, watch } from 'vue'
import {
	getWeeksForMonth,
	getWeekIndexForDate,
	formatShortDate,
	formatLongDate,
	addDays,
	isHoliday,
} from '../utils/dateUtils'
import { daysOfWeek, monthNames } from '../constants/activities'

export interface UseCalendarStateOptions {
	initialMonth?: number
	initialYear?: number
	onPeriodChange?: (month: number, year: number) => void
}

const MIN_YEAR = 2000 // minimum supported calendar year matching backend validation
const MAX_YEAR = 2100 // maximum supported calendar year matching backend validation

/**
 * Clamps a year value into the supported [MIN_YEAR, MAX_YEAR] range (2000..2100).
 * @param year - Candidate calendar year.
 * @return Clamped integer year within [2000, 2100].
 */
function clampYear(year: number): number {
	return Math.min(MAX_YEAR, Math.max(MIN_YEAR, year))
}

/**
 * Computes the initial week index for a month/year: today's week when viewing the current month, otherwise 0.
 * @param year - Target year.
 * @param month - Target month (0-11).
 * @return 0-based week index.
 */
function resolveInitialWeekIndex(year: number, month: number): number {
	const today = new Date() // get current local date
	if (year === today.getFullYear() && month === today.getMonth()) { // open directly on today's week when viewing the active month
		return getWeekIndexForDate(year, month, today)
	}
	return 0 // otherwise start at the first week of the selected month
}

/**
 * This function handles the calendar state for app.
 * It provides functions to get the weeks for a month, format dates, add days, check for holidays,
 * and handle month, year, and week changes.
 * @param options - Optional initial period and period-change callback.
 * @return An object containing the calendar state and functions to handle calendar events.
 */
export function useCalendarState(options: UseCalendarStateOptions = {}) {
	const today = new Date()
	const initialMonth = options.initialMonth ?? today.getMonth()
	const initialYear = clampYear(options.initialYear ?? today.getFullYear())

	const currentMonth = ref(initialMonth) // current month is a ref to the current month (0-11)
	const currentYear = ref(initialYear) // current year is a ref to the current year
	const currentWeekIndex = ref(resolveInitialWeekIndex(initialYear, initialMonth)) // current week index is a ref to the current week index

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
				isValid: true,
			}))
		}

		return daysOfWeek.map((dayName, index) => { // map through the days of the week and return an array of week day objects
			const date = addDays(selectedWeek.value!.start, index) // add the index to the start date of the week to get the date for the current day
			const isCurrent = date.getMonth() === currentMonth.value // check if the current day is in the current month
			const holiday = isHoliday(date) // check if the current day is a holiday (fixed Romanian + Orthodox Easter/Pentecost by default)

			return {
				key: dayName,
				name: dayName,
				dateLabel: formatShortDate(date),
				fullDateLabel: formatLongDate(date),
				isCurrentMonth: isCurrent,
				isHoliday: holiday,
				isValid: isCurrent && !holiday,
			}
		})
	})

	const validDaysForCurrentWeek = computed(() => calendarDays.value.filter(d => d.isValid).map(d => d.key)) // validDaysForCurrentWeek is a computed property that returns an array of day keys for the current week (only days that are in the current month and are not holidays)

	const monthOptions = computed(() => monthNames.map((label, index) => ({ label, value: index }))) // monthOptions (computed property) are the months of the year mapped to an index

	const yearOptions = computed(() => { // yearOptions (computed property) are the years to display in the year dropdown, clamped to [MIN_YEAR, MAX_YEAR]
		const currentYearNum = clampYear(new Date().getFullYear()) // get current year using local time, clamped to valid range
		const baseYear = clampYear(currentYear.value || currentYearNum) // get base year for the range of years to display (up to 2 before and 2 after within 2000..2100)
		const years = new Set<number>() // create a set to store the years to ensure uniqueness of the years
		const startYear = Math.max(MIN_YEAR, baseYear - 2)
		const endYear = Math.min(MAX_YEAR, baseYear + 2)
		for (let year = startYear; year <= endYear; year++) {
			years.add(year) // add years to the set within [2000, 2100]
		}
		years.add(currentYearNum) // add current year to the set if not already present
		years.add(baseYear) // add selected year to the set if not already present
		return Array.from(years).sort((left, right) => left - right) // return the years in ascending order
	})

	/**
	 * Synchronizes month and year externally without resetting today's week when re-selecting the current month.
	 * @param month - Target month (0-11).
	 * @param year - Target year.
	 */
	function setMonthYear(month: number, year: number): void {
		const clampedYear = clampYear(year)
		if (month === currentMonth.value && clampedYear === currentYear.value) {
			return
		}
		currentYear.value = clampedYear // update the current year (clamped to [2000, 2100])
		currentMonth.value = month // update the current month
		currentWeekIndex.value = resolveInitialWeekIndex(clampedYear, month) // snap to today's week if active month, else first week
	}

	/**
	 * Handles the change of the month in the calendar.
	 * @param event - The event that triggered the change of the month.
	 */
	function handleMonthChange(event: Event): void {
		const target = event.target as HTMLSelectElement | null // get the target element of the event
		const nextMonth = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
		if (!Number.isNaN(nextMonth)) { // check if the converted value is a number
			currentMonth.value = nextMonth // update the current month
			currentWeekIndex.value = resolveInitialWeekIndex(currentYear.value, nextMonth) // select today's week if current month, else 0
		}
	}

	/**
	 * Handles the change of the year in the calendar.
	 * @param event - The event that triggered the change of the year.
	 */
	function handleYearChange(event: Event): void {
		const target = event.target as HTMLSelectElement | null // get the target element of the event
		const nextYear = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
		if (!Number.isNaN(nextYear)) { // check if the converted value is a number
			const clampedYear = clampYear(nextYear)
			currentYear.value = clampedYear // update the current year (clamped to [2000, 2100])
			currentWeekIndex.value = resolveInitialWeekIndex(clampedYear, currentMonth.value) // select today's week if current month, else 0
		}
	}

	/**
	 * Handles the change of the week in the calendar.
	 * @param event - The event that triggered the change of the week.
	 */
	function handleWeekChange(event: Event): void {
		const target = event.target as HTMLSelectElement | null // get the target element of the event
		const nextWeekIndex = Number.parseInt(target?.value ?? '', 10) // convert the target value to a number
		if (!Number.isNaN(nextWeekIndex)) { // check if the converted value is a number
			currentWeekIndex.value = nextWeekIndex // update the current week index
		}
	}

	/**
	 * Shifts the week in the calendar by the given direction, crossing month/year boundaries smoothly.
	 * @param direction - The direction to shift the week (1 for next week, -1 for previous week).
	 */
	function shiftWeek(direction: number): void {
		if (weekOptions.value.length === 0) { // if there are no weeks for the current month
			return
		}

		if (direction < 0 && safeSelectedWeekIndex.value === 0) { // cross backward into the last week of the previous month
			const prevMonth = currentMonth.value === 0 ? 11 : currentMonth.value - 1
			const prevYear = currentMonth.value === 0 ? currentYear.value - 1 : currentYear.value
			if (prevYear < MIN_YEAR) {
				return
			}
			const prevWeeks = getWeeksForMonth(prevYear, prevMonth)
			currentYear.value = prevYear
			currentMonth.value = prevMonth
			currentWeekIndex.value = Math.max(0, prevWeeks.length - 1)
			return
		}

		if (direction > 0 && safeSelectedWeekIndex.value >= weekOptions.value.length - 1) { // cross forward into the first week of the next month
			const nextMonth = currentMonth.value === 11 ? 0 : currentMonth.value + 1
			const nextYear = currentMonth.value === 11 ? currentYear.value + 1 : currentYear.value
			if (nextYear > MAX_YEAR) {
				return
			}
			currentYear.value = nextYear
			currentMonth.value = nextMonth
			currentWeekIndex.value = 0
			return
		}

		const nextIndex = Math.min( // make sure we don't go out of bounds
			Math.max(safeSelectedWeekIndex.value + direction, 0), // get the next week index but make sure it's not less than 0
			weekOptions.value.length - 1, // get the next week index but make sure it's not more than the number of weeks minus 1
		)
		if (nextIndex !== safeSelectedWeekIndex.value) { // if the next index is different from the current index
			currentWeekIndex.value = nextIndex // update the current week index
		}
	}

	/**
	 * Jumps the calendar directly to today's year, month, and week.
	 */
	function goToToday(): void {
		const now = new Date()
		const targetYear = clampYear(now.getFullYear())
		const targetMonth = now.getMonth()
		currentYear.value = targetYear
		currentMonth.value = targetMonth
		currentWeekIndex.value = getWeekIndexForDate(targetYear, targetMonth, now)
	}

	// making sure week index stays within bounds whenever the number of weeks changes
	watch(weekOptions, (weeks) => {
		if (weeks.length === 0) return // if there are no weeks, return
		if (currentWeekIndex.value > weeks.length - 1) { // if the current week index is greater than the number of weeks minus 1
			currentWeekIndex.value = weeks.length - 1 // update the current week index to be the last week index
		}
	})

	// notify parent component whenever month/year change so selection persists across tabs
	watch([currentMonth, currentYear], ([nextMonth, nextYear]) => {
		options.onPeriodChange?.(nextMonth, nextYear)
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
		setMonthYear,
		handleMonthChange,
		handleYearChange,
		handleWeekChange,
		shiftWeek,
		goToToday,
	}
}
