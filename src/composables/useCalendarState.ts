import { ref, computed, watch } from 'vue'
import { getWeeksForMonth, formatShortDate, formatLongDate, addDays, isFixedHoliday } from '../utils/dateUtils'
import { daysOfWeek, monthNames } from '../constants/activities'

export function useCalendarState() {
    const currentMonth = ref(new Date().getMonth())
    const currentYear = ref(new Date().getFullYear())
    const currentWeekIndex = ref(0)

    const weekOptions = computed(() => getWeeksForMonth(currentYear.value, currentMonth.value))
    
    const safeSelectedWeekIndex = computed(() => {
        if (weekOptions.value.length === 0) return 0
        return Math.min(Math.max(currentWeekIndex.value, 0), weekOptions.value.length - 1)
    })
    
    const selectedWeek = computed(() => weekOptions.value[safeSelectedWeekIndex.value] ?? null)

    const calendarDays = computed(() => {
        if (!selectedWeek.value) {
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

        return daysOfWeek.map((dayName, index) => {
            const date = addDays(selectedWeek.value!.start, index)
            const isCurrent = date.getMonth() === currentMonth.value
            const isHoliday = isFixedHoliday(date)

            return {
                key: dayName,
                name: dayName,
                dateLabel: formatShortDate(date),
                fullDateLabel: formatLongDate(date),
                isCurrentMonth: isCurrent,
                isHoliday: isHoliday,
                isValid: isCurrent && !isHoliday
            }
        })
    })

    const validDaysForCurrentWeek = computed(() => calendarDays.value.filter(d => d.isValid).map(d => d.key))

    const monthOptions = computed(() => monthNames.map((label, index) => ({ label, value: index })))
    
    const yearOptions = computed(() => {
        const currentYearNum = new Date().getFullYear()
        const baseYear = currentYear.value || currentYearNum
        const years = new Set<number>()
        for (let year = baseYear - 2; year <= baseYear + 2; year++) years.add(year)
        years.add(currentYearNum)
        years.add(currentYear.value)
        return Array.from(years).sort((left, right) => left - right)
    })

    function handleMonthChange(event: Event) {
        const target = event.target as HTMLSelectElement | null
        const nextMonth = Number.parseInt(target?.value ?? '', 10)
        if (!Number.isNaN(nextMonth)) {
            currentMonth.value = nextMonth
            currentWeekIndex.value = 0
        }
    }

    function handleYearChange(event: Event) {
        const target = event.target as HTMLSelectElement | null
        const nextYear = Number.parseInt(target?.value ?? '', 10)
        if (!Number.isNaN(nextYear)) {
            currentYear.value = nextYear
            currentWeekIndex.value = 0
        }
    }

    function handleWeekChange(event: Event) {
        const target = event.target as HTMLSelectElement | null
        const nextWeekIndex = Number.parseInt(target?.value ?? '', 10)
        if (!Number.isNaN(nextWeekIndex)) {
            currentWeekIndex.value = nextWeekIndex
        }
    }

    function shiftWeek(direction: number) {
        if (weekOptions.value.length === 0) return
        const nextIndex = Math.min(
            Math.max(safeSelectedWeekIndex.value + direction, 0),
            weekOptions.value.length - 1
        )
        if (nextIndex !== safeSelectedWeekIndex.value) {
            currentWeekIndex.value = nextIndex
        }
    }

    watch(weekOptions, (weeks) => {
        if (weeks.length === 0) return
        if (currentWeekIndex.value > weeks.length - 1) {
            currentWeekIndex.value = weeks.length - 1
        }
    })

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
