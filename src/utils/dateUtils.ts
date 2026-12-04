/**
 * This file contains the date utility functions used in the app.
 */

import { monthShortNames, monthNames, daysOfWeek } from '../constants/activities'

/**
 * Adds a specified number of days to a given date.
 * @param date - The starting date.
 * @param days - The number of days to add (can be negative).
 * @return A new Date object with the specified number of days added.
 */
export function addDays(date: Date, days: number): Date {
	const nextDate = new Date(date) // creates a copy of the date
	nextDate.setDate(nextDate.getDate() + days) // adds the specified number of days to the date
	return nextDate
}

/**
 * Returns the Monday date of any week.
 * @param date - The starting date.
 * @return A new Date object with the Monday date of the week.
 */
export function startOfWeek(date: Date): Date {
	const weekStart = new Date(date) // creates a copy of the date
	const dayIndex = weekStart.getDay() // get the day index of the week (0-6, where 0 is Sunday)
	const offset = dayIndex === 0 ? -6 : 1 - dayIndex // calculate the offset to get to Monday
	weekStart.setDate(weekStart.getDate() + offset) // add the offset to the date
	weekStart.setHours(0, 0, 0, 0) // set the time to midnight
	return weekStart // return the Monday date
}

/**
 * Formats a date in the short format "dd Mmm".
 * @param date - The date to format.
 * @return The formatted date.
 */
export function formatShortDate(date: Date): string {
	return `${date.getDate()} ${monthShortNames[date.getMonth()] ?? ''}`.trim()
}

/**
 * Formats a date in the long format "dd Mmm yyyy".
 * @param date - The date to format.
 * @return The formatted date.
 */
export function formatLongDate(date: Date): string {
	return `${date.getDate()} ${monthNames[date.getMonth()] ?? ''} ${date.getFullYear()}`.trim()
}

/**
 * Gets the weeks for a given month and year.
 * @param year - The year.
 * @param month - The month (0-11).
 * @return An array of weeks.
 */
export function getWeeksForMonth(year: number, month: number) {
	const normalizedYear = Number.isFinite(year) ? year : new Date().getFullYear() // validate year
	const normalizedMonth = Math.min(11, Math.max(0, month)) // validate month (should be 0-11)
	const firstDayOfMonth = new Date(normalizedYear, normalizedMonth, 1) // get the first day of the month
	const lastDayOfMonth = new Date(normalizedYear, normalizedMonth + 1, 0) // get the last day of the month
	const weeks = [] // array to store the weeks

	let currentStart = startOfWeek(firstDayOfMonth) // get the first Monday of the first week in the month
	while (currentStart <= lastDayOfMonth) { // loop until the current week starts after the last day of the month
		const currentEnd = addDays(currentStart, 6) // get the last day of the current week (6 days after the start)
		const validStart = currentStart < firstDayOfMonth ? firstDayOfMonth : currentStart // adjust the start of the week if it's before the first day of the month (only days in the current month have to be considered)
		const validEnd = currentEnd > lastDayOfMonth ? lastDayOfMonth : currentEnd // adjust the end of the week if it's after the last day of the month (only days in the current month have to be considered)

		weeks.push({
			start: currentStart, // start of the current week
			end: currentEnd, // end of the current week
			label: `${formatShortDate(validStart)} - ${formatShortDate(validEnd)}`, // label for the current week
		})
		currentStart = addDays(currentStart, 7) // move to the next week
	}

	return weeks
}

/**
 * Returns the 0-based week index within the given month/year that contains targetDate.
 * @param year - The year.
 * @param month - The month (0-11).
 * @param targetDate - The target calendar date.
 * @return The 0-based week index, or 0 if not found in the given month.
 */
export function getWeekIndexForDate(year: number, month: number, targetDate: Date): number {
	const normalizedTarget = new Date(targetDate.getFullYear(), targetDate.getMonth(), targetDate.getDate())
	const targetTime = normalizedTarget.getTime()
	const weeks = getWeeksForMonth(year, month)

	for (let i = 0; i < weeks.length; i++) {
		const week = weeks[i]
		if (!week) continue
		const startTime = new Date(week.start.getFullYear(), week.start.getMonth(), week.start.getDate()).getTime()
		const endTime = new Date(week.end.getFullYear(), week.end.getMonth(), week.end.getDate()).getTime()
		if (targetTime >= startTime && targetTime <= endTime) {
			return i
		}
	}

	return 0
}

/**
 * Returns the week key for a given year, month, and week index.
 * @param year - The year.
 * @param month - The month (0-11).
 * @param weekIndex - The week index.
 * @return The week key.
 */
export function getWeekKey(year: number, month: number, weekIndex: number): string {
	const weeks = getWeeksForMonth(year, month) // get the weeks for the given year and month
	if (weekIndex < 0 || weekIndex >= weeks.length) { // validate the week index
		return ''
	}
	return `${year}-${month + 1}-${weekIndex}` // return the week key (year-month-weekIndex)
}

/**
 * Returns an array of { year, month } objects for a given number of consecutive months (default 6)
 * starting from the specified year and month.
 * @param startYear - The starting year.
 * @param startMonth - The starting month (0-11).
 * @param count - The number of consecutive months (default 6).
 * @return Array of { year: number, month: number }
 */
export function getConsecutiveMonths(startYear: number, startMonth: number, count: number = 6): Array<{ year: number, month: number }> {
	const monthsSpan: Array<{ year: number, month: number }> = []
	for (let i = 0; i < count; i++) {
		const totalMonths = startMonth + i
		const targetYear = startYear + Math.floor(totalMonths / 12)
		const targetMonth = totalMonths % 12
		monthsSpan.push({ year: targetYear, month: targetMonth })
	}
	return monthsSpan
}

/**
 * Calculates the Orthodox Easter date for a given year using Gauss's Easter algorithm.
 * More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm
 * @param year - The year.
 * @return The Orthodox Easter date.
 */
function getOrthodoxEasterDate(year: number): Date {
	const a = year % 19
	const b = year % 4
	const c = year % 7
	const d = (19 * a + 15) % 30
	const e = (2 * b + 4 * c + 6 * d + 6) % 7
	const f = d + e

	const month = (f <= 9) ? 2 : 3
	const day = (f <= 9) ? (22 + f) : (f - 9)

	const julianDate = new Date(year, month, day)
	julianDate.setDate(julianDate.getDate() + 13)
	return julianDate
}

/**
 * Calculates the Catholic Easter date for a given year using the Computus algorithm (also known as the Meeus/Jones/Butcher algorithm).
 * More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm
 * @param year - The year.
 * @return The Catholic Easter date.
 */
function getCatholicEasterDate(year: number): Date {
	const a = year % 19
	const b = Math.floor(year / 100)
	const c = year % 100
	const d = Math.floor(b / 4)
	const e = b % 4
	const f = Math.floor((b + 8) / 25)
	const g = Math.floor((b - f + 1) / 3)
	const h = (19 * a + b - d - g + 15) % 30
	const i = Math.floor(c / 4)
	const k = c % 4
	const L = (32 + 2 * e + 2 * i - h - k) % 7
	const m = Math.floor((a + 11 * h + 22 * L) / 451)

	const month = Math.floor((h + L - 7 * m + 114) / 31) - 1
	const day = ((h + L - 7 * m + 114) % 31) + 1

	return new Date(year, month, day)
}

/**
 * Checks if a given date is a public holiday.
 * By default checks fixed Romanian holidays and Orthodox Easter/Pentecost holidays.
 * Catholic Easter/Pentecost holidays are included only when includeCatholicEaster is true.
 * @param date - The date to check.
 * @param includeCatholicEaster - Whether to include Catholic Easter and Pentecost holidays (default: false).
 * @return True if the date is a holiday, false otherwise.
 */
export function isHoliday(date: Date, includeCatholicEaster: boolean = false): boolean {
	const month = date.getMonth() + 1 // months are 0-indexed, so add 1 to get the correct month
	const day = date.getDate() // days are 1-indexed
	const fixedHolidays = [
		'1-1', '1-2', '1-6', '1-7', '1-24', '5-1', '6-1',
		'8-15', '11-30', '12-1', '12-25', '12-26',
	] // hardcoded fixed Romanian public holidays
	if (fixedHolidays.includes(`${month}-${day}`)) {
		return true
	}

	const year = date.getFullYear() // get the year
	const targetTimestamp = new Date(year, date.getMonth(), date.getDate()).getTime() // get the timestamp of the date (to avoid time issues)

	/**
	 * Checks if the given date is an Easter holiday.
	 * @param easterDate - The Easter date. It can be the Orthodox or Catholic Easter date.
	 * @return True if the date is an Easter holiday, false otherwise.
	 */
	const checkEasterHolidays = (easterDate: Date) => {
		// holiday offsets relative to Easter Sunday (0):
		// -2: Good Friday (Vinerea Mare)
		//  0: Easter Sunday
		//  1: Easter Monday
		// 49: Pentecost Sunday (Rusalii)
		// 50: Pentecost Monday
		const offsets = [-2, 0, 1, 49, 50]
		for (const offset of offsets) {
			const hDate = new Date(easterDate) // create a new date object from the easter date (to avoid modifying the original date)
			hDate.setDate(hDate.getDate() + offset) // add the offset to the date
			hDate.setHours(0, 0, 0, 0) // set the time to midnight (to avoid time issues)
			if (hDate.getTime() === targetTimestamp) { return true } // if the date matches the target timestamp, it's a holiday
		}
		return false
	}

	if (checkEasterHolidays(getOrthodoxEasterDate(year))) { return true }
	if (includeCatholicEaster && checkEasterHolidays(getCatholicEasterDate(year))) { return true }

	return false
}

/**
 * Checks if a given date is a valid target day for timekeeping.
 * A target day is a day that is within the current month and is not a holiday.
 * This is used in the calendar to mark days that are not valid for timekeeping in the current month.
 * @param year - The year.
 * @param month - The month (0-11).
 * @param weekIndex - The week index.
 * @param dayName - The name of the day.
 * @param includeCatholicEaster - Whether to treat Catholic Easter/Pentecost as public holidays.
 * @return True if the date is a valid target day, false otherwise.
 */
export function isValidTargetDay(
	year: number,
	month: number,
	weekIndex: number,
	dayName: string,
	includeCatholicEaster: boolean = false,
): boolean {
	const weeks = getWeeksForMonth(year, month) // get the weeks for the given year and month
	const week = weeks[weekIndex] // get the week for the given week index
	if (!week) { return false } // if the week is not found in the array of weeks for the current month, return false
	const dayIndex = daysOfWeek.indexOf(dayName) // get the index of the day in the daysOfWeek array
	const date = addDays(week.start, dayIndex) // add the index of the day to the start of the week
	return date.getMonth() === month && !isHoliday(date, includeCatholicEaster) // return true if the date is in the current month and is not a holiday
}

/**
 * Parses an HTML date input string ("YYYY-MM-DD") into a local Date at midnight.
 * @param dateStr - The ISO date string to parse.
 * @return Local Date instance or null if invalid.
 */
export function parseIsoDateLocal(dateStr: string): Date | null {
	const trimmed = dateStr.trim()
	const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(trimmed)
	if (!match) {
		return null
	}

	const year = Number.parseInt(match[1] ?? '', 10)
	const month = Number.parseInt(match[2] ?? '', 10)
	const day = Number.parseInt(match[3] ?? '', 10)

	const parsed = new Date(year, month - 1, day)
	if (parsed.getFullYear() !== year || parsed.getMonth() !== month - 1 || parsed.getDate() !== day) {
		return null
	}
	parsed.setHours(0, 0, 0, 0)
	return parsed
}

/**
 * Counts working days (Monday-Friday excluding public holidays) between startDateStr and endDateStr inclusive.
 * Mirrors backend DocumentDataService::getWorkingDays().
 * @param startDateStr - Start date in "YYYY-MM-DD" format.
 * @param endDateStr - End date in "YYYY-MM-DD" format.
 * @param includeCatholicEaster - Whether Catholic Easter/Pentecost are excluded as holidays.
 * @return Number of working days, or null if dates are invalid or start > end.
 */
export function getWorkingDaysCount(
	startDateStr: string,
	endDateStr: string,
	includeCatholicEaster: boolean = false,
): number | null {
	const start = parseIsoDateLocal(startDateStr)
	const end = parseIsoDateLocal(endDateStr)
	if (!start || !end || start.getTime() > end.getTime()) {
		return null
	}

	let workingDays = 0
	const cursor = new Date(start)
	while (cursor.getTime() <= end.getTime()) {
		const dow = cursor.getDay() // 0 = Sun, 1..5 = Mon..Fri, 6 = Sat
		if (dow >= 1 && dow <= 5 && !isHoliday(cursor, includeCatholicEaster)) {
			workingDays++
		}
		cursor.setDate(cursor.getDate() + 1)
	}

	return workingDays
}
