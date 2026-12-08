# Frontend (Vue.js)


## Table of Contents

- [Prerequisites](#prerequisites)
- [Frontend Structure (`src/`)](#frontend-structure-src)
- [Overview](#overview)
- [Composables, Constants and Utils](#composables-constants-and-utils)
  - [src/api/activities.ts](#srcapiactivitiests)
  - [src/composables/useCalendarState.ts](#srccomposablesusecalendarstatets)
  - [src/composables/useActivityInteraction.ts](#srccomposablesuseactivityinteractionts)
  - [src/constants/activities.ts](#srcconstantsactivitiests)
  - [src/utils/dateUtils.ts](#srcutilsdateutilsts)
  - [src/utils/activityUtils.ts](#srcutilsactivityutilsts)
  - [src/utils/toastUtils.ts](#srcutilstoastutilsts)
  - [src/main.ts](#srcmaints)
  - [src/shims-vue.d.ts](#srcshims-vuedts)
- [Views and Components](#views-and-components)
  - [src/views/App.vue](#srcviewsappvue)
  - [src/views/TimetableData.vue](#srcviewstimetabledatavue)
    - [src/components/TimetableData/FileUploadSection.vue](#srccomponentstimetabledatafileuploadsectionvue)
    - [src/components/TimetableData/InfoModal.vue](#srccomponentstimetabledatainfomodalvue)
    - [src/components/TimetableData/DownloadInfoModal.vue](#srccomponentstimetabledatadownloadinfomodalvue)
    - [src/components/TimetableData/ExtractedCoursesTable.vue](#srccomponentstimetabledataextractedcoursestablevue)
  - [src/views/TimetableView.vue](#srcviewstimetableviewvue)
    - [src/components/TimetableView/CalendarHeader.vue](#srccomponentstimetableviewcalendarheadervue)
    - [src/components/TimetableView/CalendarGrid.vue](#srccomponentstimetableviewcalendargridvue)
    - [src/components/TimetableView/NewModal.vue](#srccomponentstimetableviewnewmodalvue)
    - [src/components/TimetableView/EditScopeModal.vue](#srccomponentstimetablevieweditscopemodalvue)
  - [src/views/DocumentDownload.vue](#srcviewsdocumentdownloadvue)
    - [src/components/DocumentDownload/DocumentDownloadHeader.vue](#srccomponentsdocumentdownloaddocumentdownloadheadervue)
    - [src/components/DocumentDownload/DocumentDownloadCards.vue](#srccomponentsdocumentdownloaddocumentdownloadcardsvue)
    - [src/components/DocumentDownload/DocumentSettings.vue](#srccomponentsdocumentdownloaddocumentsettingsvue)
    - [src/components/DocumentDownload/LeavePeriods.vue](#srccomponentsdocumentdownloadleaveperiodsvue)
    - [src/components/DocumentDownload/DocumentObservations.vue](#srccomponentsdocumentdownloaddocumentobservationsvue)
    - [src/components/DocumentDownload/AppFooter.vue](#srccomponentsdocumentdownloadappfootervue)

## Prerequisites

The frontend application is built using **Vue 3** and **TypeScript**, integrating seamlessly into the Nextcloud ecosystem.

**Prerequisites:**
- Development requires **Node.js** and **npm** (at the current LTS versions, usually declared in the `package.json` file under the `engines` field, for example Node 24 and npm 11).
- It is recommended to use **nvm** (Node Version Manager) to quickly install and switch between the correct Node.js versions using simple commands like `nvm install` or `nvm use`.

**Build and Code Quality Scripts:**
Because code written in Vue, TypeScript, and CSS cannot be executed directly by the browser, it must be compiled, validated, and type-checked:
- `npm install` - Installs all necessary dependencies.
- `npm run dev` - Compiles the application for the development environment.
- `npm run watch` - Compiles the application and stays active, automatically recompiling every time you save a file (extremely useful during development).
- `npm run build` - Compiles and minifies (compresses) the code for production, optimizing it for end users.
- `npm run lint` - Runs ESLint to validate code quality and syntax for JavaScript, TypeScript, and Vue components.
- `npm run stylelint` - Runs Stylelint to check for CSS code quality.
- `npx tsc --noEmit` - Performs strict static type-checking of TypeScript and Vue SFC components without emitting compiled code.

**Rule for commits:** The compiled code (generated for production) *must* be included in the commit! Before pushing changes to the server (`git push`), make sure you have run the production build (e.g., `make build-js-production` or `npm run build`) and committed the resulting files.

(Official Nextcloud docs: https://docs.nextcloud.com/server/latest/developer_manual/server/code-front-end.html)

## Frontend Structure (`src/`)

All the source code responsible for the user interface is organized in the `src/` folder. This architecture clearly separates visual logic from server communication:

```bash
src/
├── api/          # network logic; functions that make HTTP requests to the backend
├── components/   # reusable UI components (modals, specific buttons, forms, etc.) (used by the views)
├── composables/  # application logic and state management; where the downloaded data is kept in memory and reusable functions
├── constants/    # global variables and values (e.g., colors, standard IDs, predefined lists)
├── utils/        # helper functions (e.g., date parsing, time calculations)
├── views/        # main pages/screens of the application (e.g., TimetableView, TimetableData, DocumentDownload)
├── main.ts       # entry point; instantiate Vue and "attach" it to the base Nextcloud page
└── shims-vue.d.ts # typescript declarations to allow importing vue components
```

## Overview

The following diagram illustrates the high-level architecture of the Vue frontend and its interaction with the Nextcloud backend:

```mermaid
graph TD
    subgraph Frontend [Vue.js Frontend]
        direction TB
        M[main.ts<br/>Entry Point] -->|Mounts| A[App.vue<br/>Root Component & Navigation]
        
        subgraph Views [Main Views]
            direction LR
            A -->|activeTab='data'| TD[TimetableData.vue<br/>File Upload]
            A -->|activeTab='view'| TV[TimetableView.vue<br/>Calendar/Timetable]
            A -->|activeTab='download'| DD[DocumentDownload.vue<br/>PDF/Excel Exports]
        end

        subgraph Core [Logic & Utilities]
            C[composables/<br/>State Management]
            U[utils/<br/>Date & Time Helpers]
        end
        
        subgraph Network [API Layer]
            API[api/<br/>Axios / HTTP Requests]
        end

        Views -.-> C
        Views -.-> U
        Views --> API
    end

    subgraph Backend [Backend]
        BC[ActivityController]
    end

    API <-->|JSON over HTTP| BC
```

## Composables, Constants and Utils

### [src/api/activities.ts](../src/api/activities.ts)

- This file contains the API request functions that handle the communication between the frontend and the backend (controllers). All functions use the `@nextcloud/axios` library to make HTTP requests to the Nextcloud server. `@nextcloud/axios` is a customized wrapper around axios which adds extra functionality for Nextcloud applications. It automatically handles the CSRF token validation which would otherwise be required for POST/PUT/DELETE requests, so the developer does not have to bother themselves with security matters. *Axios* is used to automatically make HTTP requests to the backend controllers and also to handle and process JSON responses.
- The `generateUrl` function from `@nextcloud/router` is used to generate the correct URL for the Nextcloud API. It receives a relative URL and automatically adds the base URL of the Nextcloud instance, including the app ID. For example, `generateUrl('/activities')` would return `'/index.php/apps/my-app/activities'`.
- Each function in this file makes a HTTP request and uses `async` which basically permits code in the function to run asyncronously, meaning that the lines which contain the `await` keyword won't stop the entire frontend code execution and will be frozen, until they receive a response. *An async function declaration creates an AsyncFunction object. Each time when an async function is called, it returns a new Promise which will be resolved with the value returned by the async function, or rejected with an exception uncaught within the async function. Async functions can contain zero or more await expressions. Await expressions make promise-returning functions behave as though they are synchronous by suspending execution until the returned promise is fulfilled or rejected. The resolved value of the promise is treated as the return value of the await expression. Use of async and await enables the use of ordinary try / catch blocks around asynchronous code* (https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Statements/async_function). Each function header also contains the `export` keyword, which means that the function can be imported and used in other files.
```
GET — Retrieves data without side effects.
POST — Submits data to create a new resource.
DELETE — Removes the specified resource.
```
(https://api7.ai/learning-center/api-101/http-methods-in-apis)

Each function in this file has the following structure:
```typescript
export async function functionName(arguments) {
    const response = await axios.method(generateUrl('/relative/url'), arguments);
    return response.data;
}

// an overview of the functions in this file:
fetchActivities() // GET request to the Nextcloud API to fetch all activities for the logged in user
saveActivity(payload: any) // POST request to the Nextcloud API to save a single activity,
saveActivitiesBulk(courses: Course[]) // POST request to the Nextcloud API to save multiple activities
deleteActivityRequest(id: number | string, scope: 'current' | 'all' = 'current') // DELETE request to the Nextcloud API to delete an activity
deleteAllActivitiesRequest() // DELETE request to the Nextcloud API to delete all activities
uploadExcelFile(formData: FormData) // POST request to the Nextcloud API to upload an Excel file
```
- Each function returns a response, which contains the data from the axios response. `fetchActivites()`, `saveActivity()`, `saveActivitiesBulk()` returns an array of activities or the saved/modified activities, while `deleteActivityRequest()`, `deleteAllActivitiesRequest()` return a success/failure message and `uploadExcelFile()` returns the parsed activities from the uploaded excel file.
- The `uploadExcelFile()` function uses a `FormData` object because standard `JSON` payloads cannot efficiently handle binary data like an Excel `.xlsx` file. By using `FormData` along with the `multipart/form-data` header, the physical file is correctly packaged and sent to the server as a native file upload which can be found by the PHP backend using something like `$uploadedFile = $this->request->getUploadedFile('file');` (Nextcloud handles the `$_FILES` superglobal array automatically using the `IRequest` wrapper library).

### [src/composables/useCalendarState.ts](../src/composables/useCalendarState.ts)
`ref` (reference) is used in Vue to create a reactive variable. Each time the value of a ref changes, the component will re-render to reflect the change. This is useful for keeping the UI in sync with the state of the application.
`computed` is used in Vue to create a computed property. A computed property is a property that is computed from other reactive variables. `computed` will keep the result of its operations cached until one of its reactive dependencies changes, at which point it will re-compute the cached value.

This function is used to handle the calendar state for the app, keeping the calendar on track with the current selected month and week. It optionally accepts a `UseCalendarStateOptions` object (`initialMonth`, `initialYear`, and an `onPeriodChange(month, year)` callback) so `TimetableView.vue` can stay synchronized with the root month/year state in `App.vue` when navigating across tabs or refreshes.

`currentMonth` is a ref to the current month.
`currentYear` is a ref to the current year.
`currentWeekIndex` is a ref to the current week index, initialized via `resolveInitialWeekIndex()` (defaulting to the week that contains today when the initial month/year matches the current date, or `0` otherwise).
`weekOptions` is a computed property that returns an array of week objects for the current month (a month in a year can have 4, 5, 6 weeks, depending on the month and year - this is adapted to the timekeeping document week/month logic).
`safeSelectedWeekIndex` makes sure that the current week index is always within the range of the week options.
`selectedWeek` is a computed property that returns the week object for the current week index (if there is a week object available, otherwise it returns null)
`calendarDays` is a computed property that dynamically generates an array of the 7 days for the currently selected week. For each day, it calculates the exact date, formats it, and determines if it belongs to the currently viewed month (isCurrentMonth) and if it is a weekend or public holiday (isHoliday, using legal fixed holidays + Orthodox Easter/Pentecost by default). Finally, it flags the day as isValid (meaning hours can be logged) strictly if it is both in the current month and not a holiday. To compute this property, several utility functions from [src/utils/dateUtils.ts](../src/utils/dateUtils.ts) are used. A week object has the following structure:
```typescript
{
    key: dayName,
    name: dayName,
    dateLabel: formatShortDate(date),
    fullDateLabel: formatLongDate(date),
    isCurrentMonth: isCurrent,
    isHoliday: holiday,
    isValid: isCurrent && !holiday
}
```
`validDaysForCurrentWeek` is a computed property that filters out of `calendarDays` only the valid days of the week (the ones that are in the current month and not a holiday) using the `isValid` property from `calendarDays`.
`monthOptions` (computed property) are the months of the year mapped to an index.
`yearOptions` (computed property) are the years to display in the year dropdown and are calculated using the `currentYear` ref and `Date` methods. It returns an array containing up to 2 years before and 2 years after the active year, plus the current year if outside that window, all clamped within `[2000, 2100]` (`MIN_YEAR..MAX_YEAR` matching backend validation and `shiftWeek` boundaries) and stored in ascending order.
`setMonthYear(year, month)` programmatically updates both month and year while resetting `currentWeekIndex` to `0` (used by `App.vue` sync watchers). `shiftWeek(delta)` navigates continuously across month and year boundaries (stepping backward from week 0 into the last week of the previous month, or forward past the last week into week 0 of the next month). `goToToday()` jumps `currentYear`, `currentMonth`, and `currentWeekIndex` directly to today's week.
`handleMonthChange`, `handleYearChange`, `handleWeekChange` are functions that respond to the event of selecting different month, year or week values from the dropdowns of the calendar. They handle these events by getting the target element of the event `const target = event.target as HTMLSelectElement | null` and calculating the new values for `currentMonth`, `currentYear` and `currentWeekIndex` by parsing the value of the target of the event as a `Number` so it can be used as an index. Vue uses `@change` as an event listener in its `<template>` section where the event handler function is specified and the event data is passed as argument to this function.
`watch` works almost in the same way as `computed`, but while `computed` only calculates the new value if it is requested, `watch` calculates the new value no matter if it is needed or not any time its variable changes. `watch` receives as argument the variable it watches and a function to execute when that variable changes; the function receives as argument the new value of the watched variable.
- The final return block exposes the reactive state variables, computed properties, and navigation/event handler functions (`setMonthYear`, `shiftWeek`, `goToToday`, etc.) so that the importing Vue component can access them and bind them to the HTML template.

### [src/composables/useActivityInteraction.ts](../src/composables/useActivityInteraction.ts)

- This composable encapsulates all the interaction states and event handlers related to dragging, dropping, and resizing activity cards on the calendar.
- It receives an options object containing:
    - `checkOverlap`: a callback function that checks if a target time slot overlaps with another activity in the calendar.
    - `triggerEditScope`: a callback function that opens the scope selection modal to decide whether changes are saved for the current week only or all weeks.
- It uses the following refs:
    - `draggedCourse`: the activity card that is currently being dragged.
    - `isResizing`: a boolean flag that indicates whether an activity card is currently being resized.
    - `resizingCourse`: the activity card that is currently being resized.
    - `startY`: the starting y-coordinate of the mouse when dragging or resizing an activity card.
    - `initialDuration`: the initial duration of the activity card that is being resized.
    - `resizeDirection`: the direction of the resize operation, either 'top' or 'bottom'.
    - `initialStartTimeHour`: the initial start time hour of the activity card that is being resized.
    - `wasResized`: a boolean flag that indicates whether an activity card has been resized, used to prevent the edit modal from opening immediately after a resize operation.
    - `hoveredCell`: the identifier of the calendar cell that is currently being hovered over.
- It implements the following functions
    - `onDragStart(event: DragEvent, course: Course)` handles the start of the drag operation, being triggered by `CalendarGrid` when it detects a drag event generated by the DOM. It assigns the currently dragged activity to `draggedCourse` and configures the cursor to `'move'` mode using `event.dataTransfer.effectAllowed = 'move'`.
    - `onDrop(event: DragEvent, newDay: string, newTime: string)` is called when the user drops the activity card on an empty cell (specified by `newDay` and `newTime`). It calculates the new `end_time` based on the `duration_hours` of the dragged activity. It checks for overlaps and if there are none, it updates the activity's `day`, `start_time`, `end_time`, and `duration_hours`. Finally, it calls `triggerEditScope` to handle the selection of the scope of the activity through the modal.
    - `handleDragEnd()` resets the drag state at the end of the action.
    - `handleCourseClick(course: Course, openEditModal: (course: Course) => void)` is called when the user clicks on an activity card. It checks if the activity card has been resized to not open the edit modal in that case. It then opens the edit modal after the check using `openEditModal(course)`.
    - `initResize(course: Course, event: MouseEvent, direction: 'top' | 'bottom' = 'bottom')` is called when the `mousedown` event is triggered on the resize handles of an activity card. It saves the start position of the mouse (`clientY`), the initial `duration_hours` of the activity and the activity object itself. It automatically adds the global event listeners on `window` object for `mousemove` and `mouseup` to track the cursor movement on the screen using the bound functions `onMouseMove` and `onMouseUp`, described below (these functions are now automatically called by the browser whenever the event is triggered). Now everything is prepared for the resizing of the activity.
    - The height of a CSS cell in my calendar is exactly **81 pixels**. This value is used to calculate the new duration of the activity when resizing, by calculating the difference in pixels between the current and starting y-coordinate of the mouse and dividing it by 81 (the height of a cell). `onMouseMove(event: MouseEvent)` calculates the difference in pixels on the Y-axis (`const deltaY = event.clientY - startY.value`) and converts it to the number of hours added/subtracted: `hoursAdded = Math.round(deltaY / 81)`. There are two directions in which the activity card can be dragged:
        - `'bottom'`: the added hours are added to the initial duration of the activity; calculates the new start hour and end hour of the activity, the limit being hour 22; it checks for overlaps and updates the values of the currently `resizingCourse` with the new times.
        - `'top'`: the added hours are subtracted from the initial duration of the activity; calculates the new start hour and end hour of the activity, the limit being hour 8; it checks for overlaps and updates the values of the currently `resizingCourse` with the new times.
    - `onMouseUp()` removes the event listeners from the `window` object and resets the `isResizing` and `resizingCourse` variables. It formats the new times for the edited activity and calls `triggerEditScope` to handle the selection of the scope of the activity through the modal and transfer the activity data towards saving. It also provides a timeout so the click event is not triggered immediately after the resize operation.
- The drag and drop logic is handled automatically using HTML and is described below at the `CalendarGrid.vue` file.

### [src/constants/activities.ts](../src/constants/activities.ts)
- This file stores all the fixed values that are used in the frontend code throughout the application.
- `monthNames` `monthShortNames` `daysOfWeek` are arrays that store the names of the months and days of the week. They are used for rendering the table header of the calendar and labels in the UI. `timeSlots` is used to define until which hour the calendar grid is being rendered (how many rows it has) and `availableHours` is used to define the time intervals that activities can take place in. Each activity sub-category in the calendar has a specific color and border color which is defined in the `activityColors` object. For example, `Curs` has a background color of `#0082c922` and a border color of `#0082c9`. Because each category in the annex has a sub-category in the monthly timekeeping sheet, `activityTypeGroups` maps each sub-category to its parent category.
Example:
```typescript
const activityTypeGroups = [
    {
        label: 'Categoria A I',
        options: ['Curs', 'Seminar', 'Laborator', 'Proiect']
    },
    ... // and so on
];
```
- Because some activities have a longer name, `activityTypeLabels` maps each activity to a shorter name. Example: `"Documentare oportunități de finanțare proiecte": "Documentare oportunități finanțare"`. This is done by using a `Record<string, string>` which is an object that maps keys of type `string` to values of type `string`. The `getActivityTypeLabel(type: string)` returns the shorter activity type name if it exists.

### [src/utils/dateUtils.ts](../src/utils/dateUtils.ts)
- This includes all the utility functions of the app related to date calculations for the calendar and other functionalities. It contains multiple helper functions that handle date calculations. Most of these functions use methods from `Date`.
- `addDays(date: Date, days: number)` simply adds a specified number of days to a given date. 
- `startOfWeek(date: Date)` calculates the Monday of the week that the date given as argument to the function is; it does this by calculating an offset based on the day index of the week (0-6, where 0 is Sunday), i.e. if the given date is a Monday, the offset will be 0, if it is a Tuesday, the offset will be -1, and so on (it uses the formula `offset = dayIndex === 0 ? -6 : 1 - dayIndex`); the date of the Monday is obtained by subtracting the offset from the given date.
- `formatShortDate(date: Date)` formats a date in `dd Mmm` format and `formatLongDate(date: Date)` formats a date in `dd Mmm yyyy` format.
- `getWeeksForMonth(year: number, month: number)` returns the weeks for a specific month and year in the form of an array. This is important for the dropdown menu in the calendar from which the user selects the desired week in the selected month. The function first validates the data and calculates `firstDayOfMonth` and `lastDayOfMonth`. It uses `startOfWeek(date: Date)` to calculate the first Monday of the week that the date of `firstDayOfMonth` is in and starts a loop which runs as long as the `currentStart` date is less than or equal to the `lastDayOfMonth` date. In each iteration of the loop, it calculates the end of the current week by adding 6 days to the `currentStart` date. Then, it adjusts the `validStart` and `validEnd` dates to be within the range of the current month (so that only days in the current month are considered for the weeks). Finally, it pushes the week object into the `weeks` array and updates the `currentStart` date to the `currentEnd` date + 1 day to move to the next week. Each week object has the following structure:
```ts
{
    start: currentStart, // start of the current week
    end: currentEnd, // end of the current week
    label: `${formatShortDate(validStart)} - ${formatShortDate(validEnd)}` // label for the current week
}
```
- To have a universal identification for each week in a month, which is used by `useCalendarState.ts` but also by the database for example (`week_key`), the week key is computed using the `getWeekKey(year: number, month: number, weekIndex: number)` function, which returns the week key for a given year, month, and week index. It uses `getWeeksForMonth(year: number, month: number)` described above to get all the weeks in the given month, it validates the data, and then it returns the week key for the given week index. The week key is computed using the formula `year-month-weekIndex`.
- `getWeekIndexForDate(year: number, month: number, targetDate: Date)` returns the 0-based week index within the given month/year that contains `targetDate` (used by `useCalendarState` for `resolveInitialWeekIndex()` and `goToToday()`), defaulting to `0` if not found.
- `getOrthodoxEasterDate(year: number)` calculates the exact date of Orthodox Easter for a given year using Gauss's Easter algorithm. It first computes the date according to the Julian calendar using modulo arithmetic based on the lunar cycle and the solar year. Because the Orthodox Church still uses the Julian calendar for this calculation, the function finally adds 13 days to convert the result into the modern Gregorian calendar date, returning a `Date` object. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm
- `getCatholicEasterDate(year: number)` calculates the exact date of Catholic Easter for a given year using the Computus algorithm (also known as the Meeus/Jones/Butcher algorithm) which computes the date directly for the Gregorian calendar. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm
- Using `isHoliday(date: Date, includeCatholicEaster: boolean = false)`, the frontend can check if a date is a holiday or not. This function creates an array of hardcoded known holiday dates that occur every year, in conformity with the legislation in Romania and it first checks if the given date is part of this array. It then uses the `checkEasterHolidays` function to calculate if the given date is part of the Easter holidays. By default (`includeCatholicEaster = false`), only Orthodox Easter/Pentecost holidays are excluded automatically across the calendar grid and calculations; Catholic Easter/Pentecost dates are only included when `includeCatholicEaster` is explicitly enabled. This function also uses the offsets `[-2, 0, 1, 49, 50]` to identify the holiday dates related to the Easter holiday (`-2` for Good Friday, `0` for Easter Sunday, `1` for Easter Monday, `49` for Pentecost Sunday, `50` for Pentecost Monday). It adds these offsets to the Easter date given as parameter and checks if the given date of its parent function (`isHoliday`) matches any of the computed Easter-related holiday dates (it also uses timestamps for more accuracy). The function returns `true` if the date is a holiday, and `false` otherwise. 
- The `isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string, includeCatholicEaster: boolean = false)` function is used by the calendar to mark days that are not valid for timekeeping in the current month. A day is valid for timekeeping only if it is part of the current month and is not a holiday. It obtains the weeks in the current month using the `getWeeksForMonth()` function and checks if the week given as parameter is part of the current month. It also checks if the day name given as parametet is valid for timekeeping by looking up its index in `daysOfWeek` and adding that number to the Monday (`week.start`) of the current week. Finally, it validates that this newly computed date strictly belongs to the currently selected month and is not a public holiday. It returns `true` if the day is valid, `false` otherwise.
- `getConsecutiveMonths(startYear: number, startMonth: number, count: number = 6)` returns an array of `{ year: number, month: number }` objects representing consecutive months (default 6) starting from the specified year and month (0-11). It automatically handles the transition across year boundaries (e.g., from October of the current year through March of the following year). This is used by the "All weeks" scope logic in `TimetableView.vue` to constrain recurring activities and Excel imports to a 6-month semester window.
- `parseIsoDateLocal(dateStr: string)` parses `"YYYY-MM-DD"` strings from `<input type="date">` into local midnight `Date` instances (avoiding UTC offset day-shifts), and `getWorkingDaysCount(startDateStr: string, endDateStr: string, includeCatholicEaster: boolean = false)` counts Monday–Friday working days excluding public holidays between two ISO dates (matching the backend's `DocumentDataService::getWorkingDays()` logic so `LeavePeriods.vue` displays accurate working-day counts live).

### [src/utils/activityUtils.ts](../src/utils/activityUtils.ts)
- This file contains all the helper functions that involve activity data manipulation. It also includes the `Course` interface that defines the structure of an activity in terms of the frontend (along with `PeriodHoursSummary` for live hours summaries):
```ts
interface Course {
    id?: number | string // unique id
    activity: string // name of activity
    staff: string // name of staff that holds the activity
    original_staff?: string // preserves original parsed staff name when claimed/unclaimed in UI
    location: string // location of activity
    type: string // type of activity (sub-category)
    day: string // day of activity
    start_time: string // start time of activity
    end_time: string // end time of activity
    duration_hours: number // duration of activity
    week_key?: string // key to group activities by week (e.g. "YYYY-M-W") - this is the same week key that has been discussed above
    parent_activity_id?: number // id of parent activity
    claimed?: boolean // explicit ownership flag for extracted courses
    edit_scope?: 'current' | 'all' // target edit scope
}
```
- Two activities are the same if they have the same `parent_activity_id`. For example, if an activity is part of a recurring series (they all have the same `parent_activity_id`), then if one activity of the recurring series is edited and "All weeks" is selected, then all the activities under the same series will suffer the change. But if "Current week only" is selected and the activity is edited, then only that specific activity will be edited and it will be completely decoupled from the recurring series, by having its `parent_activity_id` set to `null` (making it a standalone activity).
- `isUuid(value?: string | null)`, `sanitizeDisplayName(name?: string | null, uid?: string | null)`, and `loadCurrentUserIdentity()` handle Active Directory / LDAP compatibility: when Nextcloud uses `user_ldap`, `uid` is a 36-character GUID rather than a human name. `loadCurrentUserIdentity()` reads `{ uid, displayName }` from Nextcloud initial state via `loadState` (`@nextcloud/initial-state`, provided by `PageController::index()` via `IInitialStateService`), and `sanitizeDisplayName()` strips control characters and suppresses raw UUID values so AD GUIDs never leak into the UI or document defaults.
- The `calculateDuration(start?: string, end?: string)` is used to calculate the `duration_hours` of an activity based on its start and end times expected as parameters in the format `HH:MM`. It validates the data and then it extracts the hours from `start` and `end` parametere (ex. `start.split(':')[0] ?? '0', 10`). Then it calculates the difference between them and it guarantees that it returns at least the value `1` in case of failure.
- `formatHour(timeString?: string)` is used to get the hour part of a string (`HH`), expecting a string in `HH:MM` format: `timeString.split(':')[0]`.
- Because many activity/staff names use diacritical marks, `normalizeText(text: string)` is used to remove them and convert the text to lowercase. It decomposes the special unicode characters in the string using `normalize("NFD")` and replaces the extra parts from them (ex. the comma from ș) with an empty string using `replace(/[\u0300-\u036f]/g, "")` (regular expression) and converts the string `toLowerCase()`.
- `isMyCourse(staffName: string, fullName: string)` is one of the most important frontend functions of the app because the app is projected to handle only the personal activities of each staff member extracted from the timetable. Discrepancies between the name that exists in the timetable and the name associated with the Nextcloud account may appear. So, the app starts by eliminating academic titles (`prof`, `conf`, `dr`, `ing`, `asist`, `lect`, `sl`, `s.l`, etc.) and tokenizing/normalizing both names into `normStaff` and `normUser` word tokens via `tokenizePersonName()` (splitting hyphens/spaces consistently for compound AD names like `"Popescu-Ionescu"` and skipping UUID inputs via `isUuid()`). After that, it handles full-name matches, dot/initial abbreviations (`"M. Popescu"` or inverted `"Popescu I."`), and distinct initial token matching (`matchInitialTokensDistinct()`) so colleagues sharing the same surname and one initial do not collide when multiple full tokens are present. There is also a single-word fallback mechanism for checking exact single-token names.
- `computePeriodHoursSummary(courses, year, month, selectedWeekIndex, includeCatholicEaster = false)` computes `weekWorkedHours`, `weekNormedHours`, `monthWorkedHours`, and `monthNormedHours` (`PeriodHoursSummary`) for the `CalendarHeader.vue` summary pills, factoring in Mon–Fri working days (`8h/day` excluding holidays), delegation precedence (`Deplasare internă` / `Deplasare externă` = `8h/day`), and non-working leave types.

### [src/utils/toastUtils.ts](../src/utils/toastUtils.ts)
- This file contains the utility functions wrapping `@nextcloud/dialogs` (`showSuccess`, `showError`, `showWarning`, `showInfo`, `showConfirmation`) to display native Nextcloud toast notifications and confirmation dialogs (replacing custom DOM `<div>` toasts and native browser `alert()`/`confirm()` dialogs).
- `showToast(message: string)` and `showSuccessToast(message: string)` display a success notification; `showErrorToast(message: string)`, `showWarningToast(message: string)`, and `showInfoToast(message: string)` show the corresponding Nextcloud toast severities; and `confirmAction(options)` opens a native Nextcloud async confirmation modal returning `Promise<boolean>`.

### [src/main.ts](../src/main.ts)
- This is the entry point of the frontend Vue.js application. It imports `@nextcloud/dialogs/style.css` for Nextcloud toast/dialog styling, initializes the Vue app with `createApp`, and uses `mount` to attach the app to `#dctistafftimekeepingapp` (defined in `templates/index.php`).

### [src/shims-vue.d.ts](../src/shims-vue.d.ts)
- This is a TypeScript declaration file. It tells the TypeScript compiler how to resolve and type import statements ending with `.vue` (Vue Single File Components), preventing compilation errors when importing `.vue` files inside `.ts` files.

## Views and Components

## [src/views/App.vue](../src/views/App.vue)
- This is the main component of the frontend Vue.js application. It is the root component of the application and contains the main layout and navigation structure. It acts as a container and a navigation router between 3 main panels and the sidebar.
Each Vue file has the following structure:
```html
<script setup lang="ts">
// This is where the logic part of the component is defined
...
</script>

<template>
  <!-- This is where the template/HTML structure of the component is defined -->
  ...
</template>

<style scoped>
/* This is where the CSS styles for the component are defined */
...
</style>
```

- The frontend Vue application uses Nextcloud Vue components for UI and `vue-material-design-icons` SVG icons (`UploadIcon`, `CalendarMonthIcon`, `DownloadIcon`). These components are imported in the **`<script>`** section from the `@nextcloud/vue` package and are used to create a consistent UI across the application. These Nextcloud components are used for full Nextcloud integration and for the components of the app to respect the Nextcloud design and UI guidelines. The Nextcloud components are used for the application layout, sidebar, tables, buttons, dropdowns, etc..
```javascript
import NcAppContent from '@nextcloud/vue/components/NcAppContent' // nextcloud Vue layout component for the main app content area wrapper
import NcContent from '@nextcloud/vue/components/NcContent' // nextcloud Vue main container layout for sidebar and content
import NcAppNavigation from '@nextcloud/vue/components/NcAppNavigation' // nextcloud Vue layout component for left-side navigation sidebar
import NcAppNavigationItem from '@nextcloud/vue/components/NcAppNavigationItem' // nextcloud Vue component for sidebar navigation items
import UploadIcon from 'vue-material-design-icons/Upload.vue' // SVG icon for the upload navigation item
import CalendarMonthIcon from 'vue-material-design-icons/CalendarMonth.vue' // SVG icon for the calendar view navigation item
import DownloadIcon from 'vue-material-design-icons/Download.vue' // SVG icon for the document download navigation item

import TimetableData from './TimetableData.vue' // view component for uploading and parsing the Excel timetable
import TimetableView from './TimetableView.vue' // view component displaying the main calendar grid and logged activities
import DocumentDownload from './DocumentDownload.vue' // view component for exporting and downloading generated Excel documents
```
The app uses reactive (`ref()`) variables to handle what's shown on the screen:
- `activeTab` holds the current value for the active tab from the sidebar: `'data'` (default), `'view'` or `'download'`; 
- `isSidebarHidden` holds the current value for the visibility of the sidebar: `true` (hidden) or `false` (shown);
- `selectedMonth` holds the current value for the selected month (initialized synchronously from `localStorage` via `readStoredNumber('dcti_selected_month', now.getMonth(), 0, 11)`, defaulting to current month): `0` (January) to `11` (December);
- `selectedYear` holds the current value for the selected year (initialized synchronously via `readStoredNumber('dcti_selected_year', now.getFullYear(), 2000, 2100)`, defaulting to current year);
- `extractedCourses` holds the array of extracted activities from the uploaded Excel timetable;
- `loggedInUserUid` holds the internal Nextcloud/AD UID (used only as a scoped key for per-user browser preferences and never displayed as a name);
- `loggedInUser` holds the UUID-safe sanitized display name of the currently logged-in Nextcloud user.
*`localStorage` is a property that allows JavaScript/TypeScript sites and apps to save key-value pairs in a web browser with no expiration date. This means the data stored persists even after the user closes the browser or restarts the computer.* (https://blog.logrocket.com/localstorage-javascript-complete-guide/) It basically acts as a simple database stored directly in the browser. I use `localStorage` multiple times in this app for a better UX (for example, to retain the last used month and year for the calendar). `localStorage` works in a simple manner with the functions `localStorage.getItem(key)`, `localStorage.setItem(key, value)` in order to interact with the stored data.
Example (storing the current active tab so if the user refreshes the page, for example, it stores the state of the `activeTab`):
```javascript
watch(activeTab, (newTab) => {
    localStorage.setItem('dcti_active_tab', newTab)
})
```
- Because data is stored in localStorage as strings, `readStoredNumber(key, fallback, min, max)` uses `Number.parseInt()` to convert the stored string back to a clamped integer within `[min, max]` and provides a fallback value if the stored string is missing or out of range.
- `initialIdentity = loadCurrentUserIdentity()` runs synchronously before the reactive state is created so `loggedInUserUid` and `loggedInUser` are immediately available from Nextcloud's `IInitialStateService` (`@nextcloud/initial-state`), replacing the legacy `window.OC.getCurrentUser()` API. Historically, Nextcloud injected the `OC` global object onto the browser's `window` root object (https://docs.nextcloud.com/server/latest/developer_manual/digging_deeper/javascript-apis.html) — even though backwards compatibility kept `getCurrentUser` working for years, using `OC` directly was discouraged and caused `userId` UUID strings to surface under LDAP/AD setups; switching to initial-state injection ensures Nextcloud 35 compatibility and cleanly separates internal `uid` from `displayName`.
- `onMounted()` registers a callback to be called after the component has been mounted (https://vuejs.org/api/composition-api-lifecycle). That means that when the app is initialized and mounted to the DOM, a callback function is executed. In `App.vue`, `onMounted()` checks `dcti_active_tab` in `localStorage` and restores `activeTab` so the previously opened tab remains selected across refreshes.
- Multiple functions that handle sidebar visibility are used: `hideSidebar()`, `openSidebar()`, `toggleSidebar()`. I have done this to enhance the main page visibility so the user can close the sidebar if they want for more space. Each of these functions use the `isSidebarHidden` reactive variable and the Nextcloud sidebar (down in the `template` section) reacts based on these variables using the `v-show="!isSidebarHidden"` directive. When the variable becomes `true`, Vue automatically hides the sidebar element from the page. Because the Nextcloud implicit styles force the main content page (`.app-content`) to have a fixed left margin to always leave space for the sidebar, even closing the sidebar would leave empty space there. To solve this, the functions add and remove the `dcti-hide-sidebar` CSS class which encapsulates the `.app-content` down in the `style` section. `toggleSidebar()` function toggles the sidebar by checking the value of the `isSidebarHidden` reactive variable. If the sidebar is hidden, it opens it by calling `openSidebar()`. If the sidebar is not hidden, it hides it by calling `hideSidebar()`.
- Below, there are multiple handler functions that are used by the custom events emitted by child components. In Vue, the child components communicate with the parent component using events. A parent component can listen for events emitted by a child component by using the `v-on` directive or the `@` shorthand (https://vuejs.org/guide/components/events). For example, `handleGoToView` below listens for the custom event `go-to-view` emitted by the `TimetableData` child component (as well as clicking the Calendar sidebar item). When this event is emitted by `TimetableData`, `handleGoToView(dataPayload)` saves any extracted activities into `extractedCourses` while preserving the currently selected `selectedMonth` and `selectedYear` (if switched directly from the sidebar without passing a payload, any unsaved `extractedCourses` already in state are kept intact so users can review or adjust their table without losing progress), updates `loggedInUser` safely through `sanitizeDisplayName`, assigns `'view'` to `activeTab`, and opens the sidebar using `openSidebar()` (because the timetable upload process automatically closes it so the table from `TimetableData` has more space on the screen). `handleGoToDownload(dataPayload)` is called when the user presses the "Next" button from the calendar view and updates `selectedMonth` and `selectedYear` to the ones in `dataPayload` (set in `navigateToDownload()` in `TimetableView.vue`), sets `activeTab` to `'download'`, and ensures the sidebar is open using `openSidebar()`.
- Example of event flow for pressing the "Next: Generate Documents" button in `TimetableView`:
```mermaid
sequenceDiagram
    autonumber
    actor User as User (Browser)
    participant CH as CalendarHeader.vue (Child of TimetableView)
    participant TV as TimetableView.vue (Child of App)
    participant App as App.vue (Parent / Root)
    participant DD as DocumentDownload.vue (Child of App)

    User->>CH: Click on "Next: Generate Documents" button
    Note over CH: Triggers local @click handler
    CH-->>TV: Emits custom event: @goToDownload (simple signal)
    Note over TV: Triggers navigateToDownload() function
    Note over TV: Reads current state: currentMonth.value and currentYear.value
    TV-->>App: Emits custom event: @goToDownload with payload: { month, year }
    Note over App: Triggers handleGoToDownload(dataPayload)
    Note over App: Updates selectedMonth.value & selectedYear.value
    Note over App: Sets activeTab.value = 'download'
    Note over App: Opens the sidebar (openSidebar)
    App->>DD: Renders the download view<br/>passing the new props (:user, :user-uid, v-model:month, v-model:year)
    DD-->>User: Displays download forms pre-filled with the selected month/year
```
- The `handleGoToUpload()` function is called when the "Back" button is pressed in the calendar view. It sets the `activeTab` to `'data'` and makes sure the sidebar is open using `openSidebar()`.

- The **`<template>`** section in this file is where the HTML structure of the component is defined. It uses official Nextcloud Vue components from the `@nextcloud/vue` library to create a consistent UI across the application. It acts as a visual router by dynamically displaying the `NcAppNavigation` component (for the sidebar) and the `NcAppContent` component (for the main content area) which can display one of the three main pages:
1.  **`TimetableData`** - Upload timetable data
2.  **`TimetableView`** - Calendar view
3.  **`DocumentDownload`** - Download documents
- Every Nextcloud Vue app has a base structure represented by `NcContent`. It is the parent container of the whole app and the `app-name` attribute tells Nextcloud the id of the app to associate global styles with it. Internally, it is separated into two big components: `NcAppNavigation` and `NcAppContent`:
1.  **`NcAppNavigation`** - The sidebar navigation component, which is used to navigate between the different sections of the app.
    - The visibility of the sidebar is reactively controlled by the `isSidebarHidden` variable.
    - Three `NcAppNavigationItem` components are used to display the three sections of the app, each rendering an accessible `vue-material-design-icons` SVG component inside its `#icon` slot:
        - `TimetableData` (`id=nav-upload`): active when `activeTab.value === 'data'`; on click, it changes `activeTab` to `'data'`; renders `<UploadIcon :size="20" />`
        - `TimetableView` (`id=nav-calendar`): active when `activeTab.value === 'view'`; on click, it calls `handleGoToView()`; renders `<CalendarMonthIcon :size="20" />`
        - `DocumentDownload` (`id=nav-download`): active when `activeTab.value === 'download'`; on click, it changes `activeTab` to `'download'`; renders `<DownloadIcon :size="20" />`
    - The sidebar options are highlighted when `:active="activeTab === 'data'"`, `:active="activeTab === 'view'"` or `:active="activeTab === 'download'"` is true.
    - *Props (short for "properties") are custom attributes used to pass data from a parent component down to a child component. This system creates a one-way data flow, meaning the child component can read the data but cannot modify it directly. By using props, you can create reusable child components that change their look or behavior based on the information the parent sends them.*(https://vuejs.org/guide/components/props)(https://www.w3schools.com/vue/vue_v-bind.php)
    - So basically, in Vue, props are used for parent -> child communication and events are used for child -> parent communication.
2.  **`NcAppContent`** - The main content area component, which is used to display the content of the current section.
    - The hamburger button in the top-left corner of the sidebar (which is part of the `NcAppNavigation` component) is used to toggle the visibility of the sidebar. It only appears when the sidebar is hidden (`v-if="isSidebarHidden"`) and when the user clicks it, it calls `toggleSidebar()` which brings the sidebar back on the screen.
    - Depending on the value of `activeTab`, Vue renders one of the three child components: `TimetableData`, `TimetableView` or `DocumentDownload`. If one component is not rendered, it is not in the DOM. This is handled by Vue and assures better performance.
        - `<TimetableData>`: is displayed when `activeTab.value === 'data'`; uses `v-model:courses="extractedCourses"` and `:current-user="loggedInUser"` so extracted courses survive tab switches; listens to `@goToView` and calls `handleGoToView()` when the user presses the "Next" button from this component (the event is emitted); it also listens to `@fileUploaded` and calls `hideSidebar()` on it: when the Excel file has been uploaded, I wanted to hide the sidebar so the table of extracted activities from the timetable is more visible.
        - `<TimetableView>`: is displayed when `activeTab.value === 'view'`; binds `v-model:month="selectedMonth"` and `v-model:year="selectedYear"` along with `:courses="hasPendingImport ? extractedCourses : []"` and `:user="loggedInUser"` so month/year selection persists across tab switches and reloads; on `@coursesImported` it resets `hasPendingImport = false` while keeping `extractedCourses` intact so returning to `Timetable file upload` preserves the upload table (while any new upload/claim/edit flips `hasPendingImport` back to `true` for automatic import on next visit); it handles the `@goToDownload` and `@goToUpload` events by calling `handleGoToDownload()` and `handleGoToUpload()`.
        - `<DocumentDownload>`: is displayed when `activeTab.value === 'download'`; passes `:user="loggedInUser"`, `:user-uid="loggedInUserUid"`, and two-way bindings `v-model:month="selectedMonth"` and `v-model:year="selectedYear"`; it listens to `@goToView` to trigger navigation back to the calendar view.
- The `App.vue` component defines custom global CSS styles that in the **`<style>`** override default Nextcloud styling to allow toggle behavior for the sidebar and define the presentation of the toggle button (because for some buggy reason the Nextcloud button wouldn't show up when I closed the sidebar programatically):
- Sidebar Visibility Overrides:
   - `body.dcti-hide-sidebar .app-navigation`: Hides the sidebar navigation panel and reduces its width to `0` when the `dcti-hide-sidebar` class is active on the `body` element.
   - `body.dcti-hide-sidebar .app-content`: Adjusts the left margin of the main content area to `0` and increases its width to `100%` with a smooth transition, utilizing the full screen area.
- Toggle Button (`.custom-toggle-btn`): Styled as an absolutely-positioned floating button in the top-left corner (`top: 16px; left: 16px`). Uses Nextcloud CSS variables (`var(--color-primary-element)` / `var(--color-primary-element-light)` with light/dark readable contrast) and contains a hover state with a smooth background color transition to `var(--color-primary-element-hover)`.

- The component hierarchy:
```mermaid
graph TD
    %% Root Component
    App["App.vue (Root)"]
    
    %% Main Panels/Views (Direct Children of App)
    TD["TimetableData.vue (Panel 1: Upload)"]
    TV["TimetableView.vue (Panel 2: Calendar)"]
    DD["DocumentDownload.vue (Panel 3: Export)"]
    
    App --> TD
    App --> TV
    App --> DD
    
    %% Child components of TimetableData
    subgraph TimetableData Components
        TD --> FUS["FileUploadSection.vue"]
        TD --> ECT["ExtractedCoursesTable.vue"]
        TD --> IM["InfoModal.vue"]
        TD --> DIM["DownloadInfoModal.vue"]
    end
    
    %% Child components of TimetableView
    subgraph TimetableView Components
        TV --> CH["CalendarHeader.vue"]
        TV --> CG["CalendarGrid.vue"]
        TV --> AM["NewModal.vue"]
        TV --> ESM["EditScopeModal.vue"]
    end
    
    %% Child components of DocumentDownload
    subgraph DocumentDownload Components
        DD --> DDH["DocumentDownloadHeader.vue"]
        DD --> DDC["DocumentDownloadCards.vue"]
        DD --> DS["DocumentSettings.vue"]
        DD --> LP["LeavePeriods.vue"]
        DD --> DO["DocumentObservations.vue"]
        DD --> AF["AppFooter.vue"]
    end

    %% Styles
    classDef root fill:#4f5d75,stroke:#2d3142,stroke-width:2px,color:#fff;
    classDef views fill:#005f73,stroke:#001219,stroke-width:2px,color:#fff;
    classDef components fill:#e9d8a6,stroke:#9b2226,stroke-width:1px,color:#000;
    
    class App root;
    class TD,TV,DD views;
    class FUS,ECT,IM,DIM,CH,CG,AM,ESM,DDH,DDC,DS,LP,DO,AF components;
```

## [src/views/TimetableData.vue](../src/views/TimetableData.vue)

- This is the first main panel of the app, and it is used to upload the Excel timetable file into the app, which extracts all the activities from the timetable and displays them in a table for the user to edit, add and claim activities before sending them to the calendar view and database.

- The **`<script>`** section imports 4 child components that are used in this parent one:
```ts
import FileUploadSection from '../components/TimetableData/FileUploadSection.vue' // the section responsible for the upload form
import ExtractedCoursesTable from '../components/TimetableData/ExtractedCoursesTable.vue' // the interactive table where the user can edit/delete/claim extracted activities from the timetable
import InfoModal from '../components/TimetableData/InfoModal.vue' // the modal that displays general information about the ideal structure of the Excel file 
import DownloadInfoModal from '../components/TimetableData/DownloadInfoModal.vue' // the modal that displays information about how to download the timetable from UPT Sharepoint
```
- This component receives props (`courses` and `currentUser`) from `App.vue` so extracted courses survive sidebar tab navigation, and uses reactive (`ref()`) and computed state to handle what's shown on the screen:
- `coursesList` is a two-way computed wrapper (`get`/`set` emitting `update:courses`) keeping extracted activities synchronized with `extractedCourses` in `App.vue` (initially empty)
- `uploadedUser` holds the sanitized display name returned from the upload endpoint
- `effectiveUser` (computed) resolves the active display name using `sanitizeDisplayName()` on `uploadedUser` and `props.currentUser` without ever falling back to an AD UUID
- `claimedCount` (computed) counts how many activities currently have `course.claimed === true`
- `showInfoModal` - controls the visibility of the `InfoModal` child component
- `showDownloadInfoModal` - controls the visibility of the `DownloadInfoModal` child component
- This component also emits (`defineEmits()`) the following events to parent components:
- `update:courses`: keeps the extracted courses array synchronized with `App.vue`
- `goToView`: emitted when user finishes editing/adding/claiming activities from the table and clicks the "Next" button, sending the list of extracted activities and `effectiveUser` as payload
- `fileUploaded`: emitted when a new file has been successfully uploaded and extracted, used to trigger the hide sidebar in `App.vue` for more space
- `showSuccessToast` and `showInfoToast` are imported from `src/utils/toastUtils.ts` and are used to show Nextcloud native toast notifications (for example summarizing auto-claimed courses or overlap skips).
- The `navigateToNextStep()` function emits the `'goToView'` event for the parent component `App.vue`, passing the list of extracted activities (`coursesList.value`) and `effectiveUser.value` as a payload, determining the transfer of the extracted and claimed activities to the calendar view.
- `handleUploadComplete(data: { courses: Course[], user: string })` is a function which is called by `FileUploadSection.vue` when the user successfully uploads an Excel file. It sanitizes `data.user` via `sanitizeDisplayName()`, preserves each course's original parsed instructor name in `original_staff`, automatically checks which activities belong to the user using `isMyCourse()` and a time overlap check across `claimedSlots`, marks matching non-overlapping courses with `claimed: true`, and updates `coursesList`. It displays Nextcloud toast feedback (`showSuccessToast` / `showInfoToast`) reporting how many courses were automatically assigned (or skipped due to overlaps) and emits the `'fileUploaded'` event for the parent `App.vue` component to hide the sidebar.
- Vue uses `v-bind` or short `:` to associate styles from the `<style>` section with the HTML elements defined in the **`<template>`** section. The `<template>` section of this component is structured into four main elements in a `<div>` container and an action bar:
1. `<FileUploadSection />`: It is permanently displayed from the beggining and listens to the `@show-info` event to open the `InfoModal` child component, `@show-download-info` to open the `DownloadInfoModal` child component and `@upload-complete` to trigger the `handleUploadComplete()` function for data storage and assignment.
2. `.nextActionBar` & `<button>`: Displayed when activities have been extracted (`v-if="coursesList.length > 0"`), showing a selection summary (`claimedCount` of total courses) and the "Next: Timetable View (`claimedCount` course(s))" button. It triggers the `@click="navigateToNextStep"` function which emits the `goToView` event to the parent `App.vue` component to change the displayed main panel. It also uses Nextcloud's CSS classes like `class="button primary"`.
3. `<ExtractedCoursesTable />`: This is the table where the extracted activities from the timetable is shown, being also visible only after activities have been extracted. `v-model` provides us with a two-way binding, meaning that the form input elements update the Vue data instance, and a change in the Vue instance data updates the inputs (https://www.w3schools.com/vue/vue_v-model.php). In this case, `v-model:courses-list="coursesList"` is used to allow the table to modify the `coursesList` directly and have that modification reflected in `TimetableData.vue` and `App.vue` (for ex. when a user claims/unclaims a course or deletes one from the table). The `v-model` automatically sends `coursesList` as a prop to the `ExtractedCoursesTable` component and listens to `update:coursesList` from the child component. `:current-user="effectiveUser"` is also passed down through a prop to the child component.
4. `<InfoModal />`: Appears when `showInfoModal` becomes true due to the `showInfo` event emitted from `FileUploadSection`. On `@close`, `showInfoModal` is set to `false` to hide the modal.
5. `<DownloadInfoModal />`: Appears when `showDownloadInfoModal` becomes true due to the `showDownloadInfo` event emitted from `FileUploadSection`. On `@close`, `showDownloadInfoModal` is set to `false` to hide the modal.
- The **`<style>`** section of this file contains basic CSS styling for `<FileUploadSection />`'s `<div>`, `.nextActionBar`, and `.selectionSummary` using Nextcloud CSS variables.

### [src/components/TimetableData/FileUploadSection.vue](../src/components/TimetableData/FileUploadSection.vue)

- This is a sub-component of `TimetableData.vue`, and as its name suggests, it is responsible for handling the upload of the Excel timetable file, sending it to the backend, processing the response and normalizing the data before passing it down to the rest of the app.

- The **`<script>`** section emits the following events: `'uploadComplete'` (which sends the extracted and normalized data to the parent component), `'showInfo'` (which opens the `InfoModal` child component), `'showDownloadInfo'` (which opens the `DownloadInfoModal` child component) and `'submitForm'` (which submits the form to the backend).
- This component uses the following reactive (`ref()`) variables:
    - `fileInput`: `ref<HTMLInputElement | null>(null)`, which is a reference to the HTML input element that handles file uploads
    - `uploadStatus`: `ref('')`, which is a reference to the upload status which renders the text shown in the UI like "Uploading...", "File uploaded successfully!" or error messages
    - `uploadError`: `ref(false)`, a boolean flag indicating whether the current `uploadStatus` represents an error so the UI can switch between neutral and error banner styling
- The `hasResponseData(error: any)` function is a TypeScript type guard which verifies at runtime is an error object caught in a `catch` block has a correct response with error data. This allows TypeScript to safely access `error.response.data.error` in the `catch` block without type errors. For example, without this function, trying to access `error.response.data.error` directly would result in a TypeScript error because the compiler doesn't know if the `error` object has a `response` property or if that `response` object has a `data` property or if that `data` object has an `error` property.
- `submitForm` is the main function here which is `async` and it is called upon form submission. It first verifies if the user uploaded a file and shows a message through `uploadStatus` variable. Because Excel files cannot be sent directly through JSON responses, I decided to use `FormData` to send the file to the backend. `FormData` is native to the browser and sends data in `multipart/form-data` format which is suitable for file uploads. Then the function proceeds with a `POST` API call to the backend (using `await` to do it asynchronously):
```typescript
const response = await axios.post(generateUrl('/apps/dctistafftimekeepingapp/upload-excel'), formData, {
    headers: {
        'Content-Type': 'multipart/form-data'
    }
})
```
- The backend parses the Excel file and returns the extracted activities and sanitized user display name (`sanitizeDisplayName(response.data.user)`) in a JSON response to the frontend. The function parses and normalizes the activities received from the backend in a standard format (time must be in `HH:MM` format, activity types must be in the format like `'Curs'`, `'Seminar'`, `'Laborator'`, `'Proiect'`, etc.) and updates `uploadStatus` with `"File uploaded successfully!"` (`uploadError = false`) and emits the `uploadComplete` event sending the extracted activities to the parent component. Errors are also handled in the `catch` block (`uploadError = true`): if the upload fails, the backend will send a message; if this message is not received correctly the frontend automatically shows an error message. The `uploadStatus` variable is also used to display errors.
- The **`<template>`** section contains a title (`<h2>`) and two buttons side by side (`.infoButtonsRow`) to open the info modal for the ideal timetable format and the download info modal explaining how to download the timetable from UPT SharePoint, a description (`<p>`), the main `<form>` with the `"post"` method and the calling of the function `submitForm` through `@submit.prevent="submitForm"` (which also prevents the default browser behavior of reloading the page when a form is submitted). The element `<input id="file" name="file" type="file" accept=".xlsx" ref="fileInput" />` accepts only `.xlsx` files and is bound to the `fileInput` variable. The upload `<button>` is also present and a `<div>` conditioned by `v-if="uploadStatus"` displaying the status of the upload described above (`[$style.status, uploadError ? $style.statusError : '']`): `<p>{{ uploadStatus }}</p>`.
- The **`<style>`** section of this file contains basic CSS styling and the CSS classes are accessed in the template using `:class="$style.className"`.
    - `.infoButtonsRow`: Uses `display: flex; flex-wrap: wrap;` (fixing the invalid CSS `flex-wrap` display value) to keep both help buttons responsive.
    - `.form`: Aligns elements vertically (`flex-direction: column`) with a constant spacing between them (`gap: 16px`) and a maximum width of `400px`.
    - `.inputGroup input`: Configures the appearance of the file selection input, using Nextcloud's global CSS variables for colors and borders (`var(--color-border)`, `var(--color-main-background)`, etc.), which ensures compatibility with Nextcloud's Dark Mode or custom themes chosen by the user.
    - `.status` & `.statusError`: Theme-adaptive status banner (`var(--color-background-dark)`, `var(--color-main-text)`, `var(--color-border)`) and error variant (`var(--color-error)`) that integrate cleanly with both Nextcloud Light and Dark Themes.

### [src/components/TimetableData/InfoModal.vue](../src/components/TimetableData/InfoModal.vue)
- This represents a modal that is displayed when the user clicks the "See ideal timetable format" button in the `FileUploadSection`. It is a child component of `TimetableData.vue` and is opened from `FileUploadSection.vue`. It represents the info about the ideal Excel file timetable format, for the activities to be extracted completely and correctly.
- The **`<script>`** defines a single event: `'close'` that is emitted when the user clicks the close button or presses the `Escape` key (`handleKeyDown` listener registered on `onMounted` / cleaned up on `onUnmounted`), and the parent component (`TimetableData.vue`) handles this event by setting the `showInfoModal` variable to `false` which hides the modal.
- The **`<template>`** section contains the overlay and the content of the modal (`role="dialog"`, `aria-modal="true"`, `aria-labelledby="info-modal-title"`). `@click.self="$emit('close')"` is used for better UX. This event is triggered only when the overlay is clicked, not when the modal content is clicked. The `<div :class="$style.modalContent">` contains the info content of the modal using theme-adaptive Nextcloud CSS variables (`--color-main-background`, `--color-main-text`, `--color-text-lighter`, `--color-background-dark`). The close `<button>` emits the close event which is handled by the parent component (`@click="$emit('close')"`).
- The **`<style>`** section contains basic CSS styling for the modal overlay and content, using Nextcloud's global CSS variables for colors and borders to ensure theme compatibility and integration in both Light and Dark themes.

### [src/components/TimetableData/DownloadInfoModal.vue](../src/components/TimetableData/DownloadInfoModal.vue)
- This represents a modal that is displayed when the user clicks the "See how to download the timetable" button in the `FileUploadSection`. It is a child component of `TimetableData.vue` and is opened from `FileUploadSection.vue`. It displays step-by-step instructions and a visual guide on how to download the official timetable Excel file from UPT SharePoint.
- The **`<script>`** imports `imagePath` from `@nextcloud/router` to resolve the path to the static guide image (`downloadInfoImagePath = imagePath('dctistafftimekeepingapp', 'timetable_download_info.jpeg')`) located in the app's `img/` directory, defines the `'close'` event, and registers a `keydown` listener (`handleKeyDown`) so pressing `Escape` closes the modal.
- The **`<template>`** section contains the overlay and the content of the modal (`role="dialog"`, `aria-modal="true"`, `aria-labelledby="download-info-modal-title"`), using `@click.self="$emit('close')"` so clicking outside the modal closes it. The `<div :class="$style.modalContent">` contains the heading, an ordered list of steps (including a link to the UPT AC timetables page), the visual guide `<img>` bound to `downloadInfoImagePath`, and the close `<button>` that emits the close event (`@click="$emit('close')"`).
- The **`<style>`** section contains the same CSS Module styling as `InfoModal.vue` for the modal overlay and content, using Nextcloud's global CSS variables for colors and borders to ensure Light and Dark theme compatibility.

### [src/components/TimetableData/ExtractedCoursesTable.vue](../src/components/TimetableData/ExtractedCoursesTable.vue)
- This file represents the table where the extracted activities are displayed before being transferred to the calendar view and database. The user can add/delete/claim/unclaim/edit activities through the UI of the table. They can also search, filter by extracted staff member, or filter only activities belonging to them.
- The **`<script>`** section contains the state variables and functions for editing and deleting activities, claiming and unclaiming activities (marking `course.claimed` true/false and preserving `original_staff`), adding new activities and updating the table when needed. It uses the following variables:
    - The component receives as props `coursesList` and `currentUser`.
    - It emits the `update:coursesList` event which is handled by the parent component (`TimetableData.vue`) and updates the `coursesList` variable in the parent component through two-way data binding.
    - Internally, it uses the `internalCourses` computed variable which is a two-way computed property that wraps `props.coursesList` and synchronizes changes with the parent component. This is useful because it allows the component to directly modify the list locally without needing to emit an event for every single change, and the parent component is automatically notified through the computed property's setter.
    - `editingIndex`: retains the index of the activity that is currently being edited in the table
    - `editForm`: a temporary object in which the modified activity data is stored until the user clicks "Save"; this prevents the app from updating the official list of activities on every key typed by the user
    - `newCourse`: retains the data introduced in the add form of a new activity (the last row in the table); it has default values (and pre-fills `staff` with `props.currentUser` when adding a personal activity)
    - `showOnlyMyCourses`: boolean variable tied to a checkbox to show only courses where `course.claimed === true`.
    - `selectedStaffFilter`: string variable tied to a `<select>` dropdown (`uniqueStaffOptions`) allowing quick filtering by any extracted department instructor (checking both `original_staff` and `staff`).
    - `searchQuery`: string variable that is used to search for specific activities in the table.
    - `filteredCoursesList`: computed variable that filters the list of activities using `course.claimed === true` (when `showOnlyMyCourses` is active), `selectedStaffFilter`, and the normalized `searchQuery` across `activity`, `staff`, `location`, `type`, and `day`.
- `getOriginalIndex(filteredIndex: number)` finds the original index of an activity from `filteredCoursesList` in `internalCourses` (the original list of activities).
- `parseHour(timeString?: string)` is a helper function that parses a "HH:MM" time string and returns the hour as an integer (e.g. "08:00" -> 8).
- `checkOverlap(day: string, startHour: number, endHour: number, excludeIndex: number = -1)` checks if the start hour and end hour of an activity on the same day overlap when the user clicks on "Claim", because two activities cannot be done at the same time in the timekeeping documents. It filters the activities currently marked as `course.claimed === true` (falling back to `isMyCourse()` when `currentUser` is present) and checks if another claimed activity on the same day overlaps (`startHour < cEnd && endHour > cStart`), returning `true` or `false`.
- `updateEditDuration()` and `updateNewCourseDuration()`: automatically calculates the duration in hours between `start_time` and `end_time` using the function `calculateDuration()`.
- `deleteCourse(index: number)`: deletes the activity at the specified index by finding the original index of the activity to delete from the filtered list and then removing it by creating an `updated` version of `internalCourses` (every time `internalCourses` is modified, `coursesList` in the `TimetableData` parent component is modified too because of the two-way binding).
- `startEdit(index: number)` and `cancelEdit()`: are used to toggle the edit mode for activities. `startEdit()` sets the `editingIndex` to the index of the activity that is being edited and copies the activity's data to `editForm`. `cancelEdit()` resets the `editingIndex` to `null` and clears the `editForm`.
- `saveEdit()`: is used to save the edited activity when the user clicks "Save". It first checks if the original activity that was being edited still exists and then checks that the selected `start_time` is before `end_time` (showing a warning toast via `showWarningToast()` on invalid interval) then updates the activity list similarly to `deleteCourse()`.
- `addCourse()`: Validates the new activity data from `newCourse` (using `showWarningToast()` if required fields or time range are invalid) and updates the `internalCourses` activity list by adding the new activity marked with `claimed: true`. It also resets the `newCourse` variable with the predefined values for the add form.
- `claimCourse(course: Course, index: number)` is used when the user clicks "Claim" on an activity. It first checks for time conflicts with the user's other claimed activities using `checkOverlap()` (displaying a warning toast on conflict) and if there are no conflicts it marks `claimed: true`, preserves `original_staff`, sets `staff` to `props.currentUser` (when non-empty), and shows confirmation via `showSuccessToast()`.
- `unclaimCourse(course: Course, index: number)` reverses a claim on an extracted row by setting `claimed: false`, restoring `staff` from `original_staff`, and displaying feedback via `showInfoToast()`.
- The **`<template>`** section of the file contains the containers `<div :class="$style.coursesContainer">` of the table including:
    - `<div :class="$style.tableHeader">` contains the header of the table which includes:
        - `<div :class="$style.headerTextContent">` that contains additional instructions and info for the user about how the table is used
        - `<div :class="$style.headerActions">` that contains the search bar (`<input type="text" v-model="searchQuery" :placeholder="..." ... />`), the staff filter dropdown (`<select v-model="selectedStaffFilter">`) populated from `uniqueStaffOptions`, and the checkbox (`<input type="checkbox" v-model="showOnlyMyCourses" ... />`) to show only claimed courses; `v-model` is used for two-way data binding here, so whenever the user types in the search bar, picks an instructor, or clicks the checkbox, the corresponding reactive filter updates automatically
    - `<div :class="$style.tableWrapper">` contains the activity table (`<table>`) header:
        ```html
            <thead>
                <tr>
                    <th>Activity Name</th>
                    <th>Type</th>
                    <th>Staff</th>
                    <th>Location</th>
                    <th>Day</th>
                    <th>Interval</th>
                    <th>Duration (hours)</th>
                    <th>Actions</th>
                </tr>
            </thead>
        ```
        - It also contains the body (`<tbody>`) of the table which is where the activities are displayed. Each row is rendered dynamically by iterating through the `filteredCoursesList` activity list using the `v-for` directive, and claimed rows receive `$style.claimedRow` (uniform row-level primary tint across all cells without interrupting column dividers). Each row uses a conditional `v-if` that tells it to render either the edit form of an activity (`editingIndex === getOriginalIndex(index)`) or the standard display of an activity (`editingIndex !== getOriginalIndex(index)`). When in editing mode, each cell in the row of the table that is being edited contains input that is bound using `v-model` with the `editForm` variable (with `.intervalInputs` wrapping the start/end time selects so they never overflow) along with the "Save" and "Cancel" buttons, each with their own events if needed.
        - Example of cell of a row while it is being edited (this one is for the day of the activity):
        ```html
        <td>
            <select v-model="editForm.day">
                <option v-for="d in daysOfWeek" :key="d" :value="d">{{ d }}</option>
            </select>
        </td>
        ```
        - Example of the buttons in the row while it is being edited:
        ```html
        <td :class="$style.actionsCells">
            <button type="button" @click="saveEdit" class="button primary" title="Save">Save</button>
            <button type="button" @click="cancelEdit" class="button" title="Cancel">Cancel</button>
        </td>
        ```
        - If the row is not in the editing mode (`editingIndex !== getOriginalIndex(index)`), the row is rendered, displaying in each cell the extracted activity data (applying `.truncateCell` on text cells while keeping `.intervalCell`, `.durationCell`, and `.actionsCells` untrimmed) along with a subtle checkmark badge (`✓`) when `course.claimed === true`, plus the "Edit", "Claim" / "Unclaim", and "Delete" buttons.
        - The last row of the table is always the "add" row where the user can add a new activity to the table. It contains empty `<input>` fields similar to the edit form and an "Add Course" button (`@click="addCourse"`) which adds the new activity to the list. The temporary data from the `<input>` fields is stored in the `newCourse` variable which is added to `internalCourses` when the user clicks the "Add Course" button, in the `addCourse()` function.
- The **`<style>`** section of this file contains the CSS styles for the table. It uses CSS Modules, meaning that classes are accessed securely through `:class="$style.className"` and are not globally scoped (the styles will only apply to the elements within this component). It is structured as follows:
    - `.coursesContainer` handles the main container styling.
    - `.tableWrapper` manages the full-width, scrollable layout of the table (`max-height: 450px`, `overflow: auto`).
    - Sticky table header & clean full-width columns:
        - The table header (`thead th`) is sticky to the top (`top: 0; z-index: 10;`) so that it remains visible when scrolling down the list, while the table columns flow naturally across the full width without sticky left/right drop shadows separating intermediate columns.
    - Nextcloud Theme Integration: Colors, backgrounds, and borders utilize Nextcloud's global CSS variables (e.g. `var(--color-border)`, `var(--color-main-background)`, `var(--color-background-dark)`, `var(--color-primary-element-light)` for `.claimedRow`), ensuring the table automatically integrates with Light Theme, Dark Mode, and custom themes.

### Overview of `TimetableData`:

This section details how the Excel parsing and editing step works, visualizing the hierarchy, parent-child communication, props, and events:

```mermaid
graph TD
    classDef main fill:#e9d8a6,stroke:#9b2226,stroke-width:1px,color:#000;
    classDef parent fill:#005f73,stroke:#001219,stroke-width:2px,color:#fff;
    classDef sub fill:#94d2bd,stroke:#005f73,stroke-width:1px,color:#000;

    App["App.vue"]:::parent
    TD["TimetableData.vue"]:::main
    FUS["FileUploadSection.vue"]:::sub
    ECT["ExtractedCoursesTable.vue"]:::sub
    IM["InfoModal.vue"]:::sub
    DIM["DownloadInfoModal.vue"]:::sub

    %% app.vue to timetabledata
    App -- "v-model:courses / prop: currentUser" --> TD
    TD -- "event: fileUploaded (hides sidebar)" --> App
    TD -- "event: goToView { courses, user } (navigates to view)" --> App

    %% timetabledata to fileuploadsection
    TD --> FUS
    FUS -- "event: showInfo (opens modal)" --> TD
    FUS -- "event: showDownloadInfo (opens download info modal)" --> TD
    FUS -- "event: uploadComplete { courses, user } (populates data)" --> TD

    %% timetabledata to extractedcoursestable
    TD -- "prop: currentUser (string)" --> ECT
    TD -- "v-model / prop: coursesList (Course[])" --> ECT
    ECT -- "event: update:coursesList (syncs edits/claims/unclaims/deletes)" --> TD

    %% timetabledata to infomodal
    TD --> IM
    IM -- "event: close (hides modal)" --> TD

    %% timetabledata to downloadinfomodal
    TD --> DIM
    DIM -- "event: close (hides modal)" --> TD
```

## [src/views/TimetableView.vue](../src/views/TimetableView.vue)

- This is the second main panel of the app which includes the calendar grid and header, as well as the add/edit modal for activities. The calendar is stored for each user in the database and the activities are imported after the user clicks on "Next: Timetable View" in `TimetableData`.

### Component Communication and Data Flow
The parent component `TimetableView.vue` coordinates the state and controls the data flow between its children using Vue props (downward flow) and custom events (upward flow):

```mermaid
graph TD
    %% Main Component
    TV["TimetableView.vue (Parent View Controller)"]
    
    %% Child Components
    CH["CalendarHeader.vue (Header / Navigation)"]
    CG["CalendarGrid.vue (Interactive Grid)"]
    NM["NewModal.vue (Add / Edit Form)"]
    ESM["EditScopeModal.vue (Confirm Scope)"]

    %% Props Flow (Down)
    TV -- "Props: month, year, week, options, hoursSummary" --> CH
    TV -- "Props: calendarDays, localCourses, user" --> CG
    TV -- "Props: show, activity, editingCourse, validDays" --> NM
    TV -- "Props: show, courseToDelete, isSaving" --> ESM

    %% Events Flow (Up)
    CH -- "Events: shift-week, go-to-today, month/year/week-change, go-to-download, go-to-upload" --> TV
    CG -- "Events: cell-click, course-click, drag/resize events" --> TV
    NM -- "Events: update:activity, update:selectedEditScope, save, close, delete" --> TV
    ESM -- "Events: confirm(scope), cancel" --> TV

    %% styling/colors
    style TV fill:#0082c9,stroke:#005e91,stroke-width:2px,color:#fff
    style CH fill:#27272e,stroke:#444,stroke-width:1px,color:#fff
    style CG fill:#27272e,stroke:#444,stroke-width:1px,color:#fff
    style NM fill:#27272e,stroke:#444,stroke-width:1px,color:#fff
    style ESM fill:#27272e,stroke:#444,stroke-width:1px,color:#fff
```

- The **`<script>`** section imports 4 child components and uses 2 composables.
```ts
import { timeSlots } from '../constants/activities' // used for the manual add modal
import { computePeriodHoursSummary, isMyCourse } from '../utils/activityUtils' // hours summary + ownership matching
import { getWeeksForMonth, getWeekKey, isValidTargetDay, getConsecutiveMonths } from '../utils/dateUtils' // weeks, keys, working days, 6-month window
import { useCalendarState } from '../composables/useCalendarState' // used to manage the calendar state
import type { Course } from '../utils/activityUtils' // used to define the type of a course
import { useActivityInteraction } from '../composables/useActivityInteraction' // used to handle the drag, drop, and resize logic for activities
import { confirmAction, showErrorToast, showInfoToast, showSuccessToast, showWarningToast } from '../utils/toastUtils' // native Nextcloud toasts and confirmation dialogs
import CalendarHeader from '../components/TimetableView/CalendarHeader.vue' // handles the calendar header (month, year, week selector)
import CalendarGrid from '../components/TimetableView/CalendarGrid.vue' // handles the calendar grid
import NewModal from '../components/TimetableView/NewModal.vue' // handles the modal for adding/editing activities
import EditScopeModal from '../components/TimetableView/EditScopeModal.vue' // handles the modal for selecting scope (current or all weeks)
```
- This component emits the following events to the parent `App.vue` (root component):
    - `'coursesImported'`: emitted when claimed activities have been successfully imported from the upload step into the calendar and database; lets `App.vue` clear `hasPendingImport` without wiping the user's extracted upload table.
    - `'goToDownload'`: tells the parent component to go to the download step (next view)
    - `'goToUpload'`: tells the parent component to go to the upload step (previous view)
    - `'update:month'` & `'update:year'`: synchronizes changes to `currentMonth` / `currentYear` back to `App.vue` (persisting the selected calendar period across tab navigation and refreshes)
- The component receives the following props from the `App.vue` component:
    - `courses`: an array of extracted activities; it is first passed from `TimetableData` when the user clicks the "Next" button through the `goToView` event to the root `App.vue` component and then it is passed down again to this component through this prop.
    - `user`: the currently logged in user's sanitized display name; respects the same flow as `courses`.
    - `month` & `year`: the active month (`0-11`) and year from `App.vue`, synced bidirectionally with `useCalendarState` via `setMonthYear()` and `onPeriodChange`.
- This component uses reactive (`ref()`) variables to handle what's shown on the screen:
    - The calendar uses `useCalendarState.ts` composable described above (configured with `initialMonth`, `initialYear`, and `onPeriodChange`) and the refs, computed properties, and navigation handlers from the composable are assigned using *destructuring assignment* and are the following:
    ```typescript
    // all calendar state variables and functions managed by the useCalendarState composable
    const {
        currentMonth, // current selected month in the calendar (0-11)
        currentYear, // current selected year in the calendar
        weekOptions, // array of computed week options for the current month
        safeSelectedWeekIndex, // safe selected week index in the calendar
        selectedWeek, // computed selected week from the week options and selected week index
        calendarDays, // array of calendar days for the current week
        validDaysForCurrentWeek, // array of valid days for the current week
        monthOptions, // array of month options for the current year
        yearOptions, // array of year options for the current month
        setMonthYear, // updates month & year programmatically (used by prop watchers)
        handleMonthChange, // handles the month change in the calendar
        handleYearChange, // handles the year change in the calendar
        handleWeekChange, // handles the week change in the calendar
        shiftWeek, // shifts the week continuously across month/year boundaries
        goToToday // jumps directly to today's week
    } = useCalendarState({ ... })
    ```
    - `localCourses`: the main reactive array containing all the activities saved in the database
    - `hoursSummary` (computed): calls `computePeriodHoursSummary(localCourses.value, currentYear.value, currentMonth.value, safeSelectedWeekIndex.value)` to compute live worked vs. normed hours (`weekWorkedHours`, `weekNormedHours`, `monthWorkedHours`, `monthNormedHours`) displayed in `CalendarHeader.vue`.
    - `isImporting`, `isSavingActivity`: boolean flags used to block the buttons from the UI and show a loader during `async` operations
    - `showAddModal`, `showEditScopeModal`: boolean flags used to show/hide the add/edit modals (`NewModal` and `EditScopeModal`)
    - `editingCourse`: stores the object of the currently edited activity when the user clicks on it or it moves it in the calendar
    - `selectedEditScope`: stores the current editing scope (`'current'` for current week and `'all'` for recurrent editing in all weeks)
    - `isFromDragOrResize`: boolean flag used to track if the edit operation was initiated from a drag or resize operation and not from the edit modal
    - `newActivity`: reactive `Course` object used to store the data of the new activity that the user wants to add to the calendar; it is initialized with empty values and populated when the user interacts with the `NewModal` component or `EditScopeModal` component.
    - The calendar view also uses the `useActivityInteraction` composable described above for drag and drop operations of the activity cards and for resizing them.
     ```ts
     // activity card drag, drop, and resize logic composable
    const {
        onDragStart, // called when a drag operation starts
        onDrop, // called when a drop operation ends
        handleDragEnd, // called when a drag operation ends
        handleCourseClick, // called when an activity is clicked
        initResize // called when a resize operation starts
    } = useActivityInteraction({
        checkOverlap: (day, startHour, endHour, excludeCourse) => checkOverlap(day, startHour, endHour, excludeCourse), // used to check for overlapping activities both in the same week and across weeks when applying changes to all weeks
        triggerEditScope: (course) => { // called when an edit operation is triggered for an existing activity
            editingCourse.value = course // setting the course to edit
            newActivity.value = { ...course } // copying the course to edit to the new activity
            isFromDragOrResize.value = true // setting the flag to true to indicate that the edit operation was initiated from a drag or resize operation
            showEditScopeModal.value = true // showing the edit scope modal
        }
    })
    ```
    - `currentWeekCoursesMap`: is an efficient way on looking up the activities in the calendar. It filters the existing activities in `localCourses` based on the current week `currentWeekKey` (calculated using `getWeekKey()`) and builds a `Map` object with the key format `'${day}_${startTime}'`. This allows for quick lookups of activities when rendering the calendar grid, as it avoids iterating through the entire `localCourses` array for each cell, reducing the complexity from `O(N)` to `O(1)`. So basically, it retains the same characteristics of `localCourses` but optimized for the current week view to avoid looking up `localCourses` only when the user switches the week or when the user adds, deletes or imports activities.
    - `hasOverlapAcrossWeeksWhenApplyingToAll(): boolean` is used to check if the extension of an activity (or editing it) using "All weeks" option overlaps with activities already saved at that date. It recursively searches in all the valid months and weeks ignoring instances of the same activity.
        - It starts by checking whether `editingCourse` is a standalone/decoupled activity (`parent_activity_id == null`), returning `false` immediately so editing an orphan with `All weeks` never triggers a false cross-week overwrite prompt; otherwise it extracts the target day from `newActivity` or `editingCourse`.
        - When selecting "All weeks" option, the activity spans **6 consecutive months** starting dynamically from the currently selected calendar month and year (computed via `getConsecutiveMonths(currentYear.value, currentMonth.value, 6)`).
        - The function builds the `targetWeeks` set based on these 6 consecutive months, extracting all the weeks for each month using utility functions from `dateUtils.ts`: `getWeeksForMonth()`, `isValidTargetDay()`, `getWeekKey()`. 
        - It then builds up a set of the ids of the activities we want to exclude from the overlap check because we don't care about the sibling activities or the current activity that is being edited. The helper `isSibling` strictly checks identity (`c.id === editingCourse.value.id` or matching `parent_activity_id`, falling back to identical fields only when no `id` or `parent_activity_id` exists — preventing decoupled standalone activities or unrelated same-named activities on different time slots from being falsely excluded).
        - Then, the function goes through the `localCourses` list and checks if there is an overlap in any of the target weeks by omitting sibling activities, activities from different days, activities from different weeks; for activities for the current edited activity day and week it finally checks if the start time and end time overlaps with any other activities in that day and week.
    - `fetchCoursesFromDB()` fetches all the activities from the database using a `GET` request through `axios`, through route `/apps/dctistafftimekeepingapp/activities`. It runs on mount (and when `initializeCourses()` runs) even if `props.user` (sanitized displayName) is empty—because Nextcloud session authentication on the backend already scopes queries to the current user (avoiding blank calendars for AD test accounts with empty display names). It assigns the results to `localCourses` and displays errors via `showErrorToast()`.
    - `getCourseAtSlot(day: string, time: string)` gets the course at the given day and time slot using the discussed above `currentWeekCoursesMap`.
    - `openAddModal(day: string, time: string)` is called when the user clicks an empty cell in the calendar. It explicitly resets `editingCourse.value = null` (so a previously opened edit session can never linger into Add mode), calculates the end time and start time of the slot, resets the scope of modification to "Current week only", and opens `NewModal` for adding a new activity. It also resets the `newActivity` ref with the calculated start time and end time. If the slot already contains an activity it redirects to `openEditModal()` (this function is not triggered when the user clicks on the "Add Activity" button, in that case, `openGenericAddModal()` will be triggered). `closeAddModal()` similarly resets `showAddModal.value = false` and clears `editingCourse.value = null`.
    - `openEditModal(course: Course)` prepares the state for editing an already existing activity by setting `editingCourse` to the selected activity, setting the `selectedEditScope` to `'current'` as default and creating a copy of the activity to edit stored in the `newActivity` ref. The calendar view uses `NewModal` for both adding and editing activities by using the `showAddModal` variable. This variable transmits to `NewModal` the fact that it is in "edit" mode, this is why `NewModal` is a generic modal for both adding and editing activities.
    - `checkOverlap(...)` works similarly to the other functions for checking overlaps. It checks if in a certain `day` in a specific time range, there exists a saved activity, excluding the activity given as parameter. It starts by getting the week key of the week to check the overlap in, and it iterates over the list of `localCourses` to check for overlaps using the standard condition: `startHour < cEnd && endHour > cStart` only in the specified day and week as parameter.
    - `generateUniqueParentId(extraUsedIds?: Set<number>): number` generates a positive integer `parent_activity_id` (`1..1,000,000,000`) for grouping recurring activities while guaranteeing no collisions. It collects all existing `parent_activity_id` values from `localCourses` into a `Set` and re-generates in a `do ... while` loop if a collision is detected against either `localCourses` or `extraUsedIds` (an optional `Set` tracking IDs allocated within the same bulk Excel import loop).
    - `persistActivity()` is called when the user confirms the edits or adding an activity from a modal.
        - It runs basic checks to ensure the activity is valid (activity name, type, start time and end time are not empty), showing `showWarningToast()` if incomplete or invalid.
        - It uses `checkOverlap()` described above to check for overlaps with other activities (excluding itself) if the `selectedEditScope` is `'current'`, because we only have to checks for the current week in this case. If the activity overlaps it shows a warning toast (`showWarningToast()`) and prevents the persistence of the activity.
        - It uses `hasOverlapAcrossWeeksWhenApplyingToAll()` described above to check for overlaps across all weeks in the 6 consecutive months if `selectedEditScope` is `'all'`. In this last case, if the activity overlaps with any other activity it awaits `confirmAction()` (a native Nextcloud confirmation dialog) warning that this activity will overwrite overlapping events. I chose this logic because if an activity spans over all weeks, then it must be an important recurring one and I recommend when working with the calendar, to start with those repeating activities and then move on with the smaller ones that only occur in specific weeks.
        - `isSavingActivity` is used here to show the loading state, because updating the database and the calendar state might take 1-2 seconds. I also ran into issues where the user could click the save button multiple times and the activity would be saved multiple times, so the loading state locks the buttons.
        - If the activity is a new one and the scope is applied to "All weeks", then it will be saved in bulk and all those recurring activities will have the same `parentActivityId` generated via `generateUniqueParentId()` (ensuring no collision with existing series in `localCourses`). This allows us to identify all recurring activities belonging to the same series and thus perform operations on them. For example, if the user wants to delete or edit an activity, all recurring activities with the same `parentActivityId` will be affected. The same applies to editing the scope of an activity, if the user wants to change an activity that has the scope "All weeks", all activities with the same `parentActivityId` will be affected. The function iterates through the 6 consecutive months starting from the currently selected month in the calendar (via `getConsecutiveMonths(currentYear.value, currentMonth.value, 6)`) and builds the list of target weeks based on the current date and input field data from the modal, then it uses a `POST` request at route `/apps/dctistafftimekeepingapp/activities/save-bulk` to save the list of activities and fetches the activities from the database again to refresh the activities in the calendar.
        - If the scope is set to "Current week only" then the activity is saved by `POST` request at route `/apps/dctistafftimekeepingapp/activities/save` and activities are fetched again from the database using `fetchCoursesFromDB()`.
        - This function is also called when an activity is edited using drag and drop or resizing.
    -  `deleteCourse(course: Course, event?: Event)` is called when the user clicks on the delete button on the activity card (or from inside `NewModal`). Because the delete button is on the activity card where when we click, the edit modal renders on the screen due to the `@click` event, I used `event.stopPropagation()` to prevent this from happening when the user clicks the delete button. The value of the `courseToDelete` is set to the activity in the card and the edit scope modal is shown on the screen for the user to select whether they want to apply the change to the current week or all weeks.
    - `initializeCourses()` is probably the most complex function in this component. It executes at mounting of the component (`onMounted`) or when `props.courses` receives newly uploaded courses.
        - First it fetches the existing activities from the database using `fetchCoursesFromDB()`.
        - Then, it reads the extracted courses passed from `App.vue` (`props.courses`), filtering primarily for courses explicitly marked with `course.claimed === true` (falling back to `isMyCourse()` when `claimed` is undefined and `props.user` is non-empty). Activities are also mapped by week using `coursesByWeek` and their week keys.
        - The `validWeeksByDay` is calculated to include all the active and valid weeks which contain working days across the 6 consecutive months starting from the current selected calendar month. The result is a `Map` where the key is a weekday (ex. `Monday`) and the value is a list of all the week days (`week_key`) where that day is a working week by using the helper function described above `isValidTargetDay()`.
        - Then, the function runs a a double loop: `for(const ec of myExcelCourses)` iterating through the extracted activities from the Excel file and `for (const weekKey of targetWeeks)` where `targetWeeks` represents the previously calculated working dates. It then verifies if the activity is a duplicate by checking if another activity has exactly the same properties and it also checks for overlaps with other activities in that same week, skipping the activity if it's overlapping and incrementing `skippedCount`. 
        - If the acticity passes through all of those checks then the function removes any `id` associated with the activity (it's going to create a new one when storing it in the database) and associates with it a unique `parent_activity_id` via `generateUniqueParentId(batchParentIds)`. The activity is being pushed to the `localCourses` list with a temporary id. The activity is also added to the list of the current week's activities to ensure that further activities won't overlap and won't duplicate. It also updates `coursesByWeek` map to include the new activity in the current week's list of activities, for a better performance.
        - In the final part of the function, the activities are saved once again using the bulk-save `POST` request at route `/apps/dctistafftimekeepingapp/activities/save-bulk`. The temporary ids are being replaced with actual ones when `fetchCoursesFromDB()` is called after the request.
        - Using `skippedCount`, a Nextcloud info toast (`showInfoToast()`) is shown to let the user know that some activities were skipped due to overlapping/duplicates, or `showSuccessToast()` on clean import.
        - The `coursesImported` event is emitted so `App.vue` marks the pending import batch as completed (`hasPendingImport = false`) while preserving the extracted table across tab switches.
    - `openGenericAddModal()` is used to open the normal Add modal that is used when the user adds a fresh new activity. It fills the `newActivity` state with default fields and sets `editingCourse` to `null` (to let the template know that we are not in edit mode) and sets the `showAddModal` to `true` to show the modal.
    `onCourseClick(course: Course)` handles the click event on the calendar grid using the helper `handleCourseClick()` from `useActivityInteraction` with the parameter `openEditModal` as callback function.
    - `resetCalendar()` is called when the user clicks on the "Reset" button, awaits confirmation from the native Nextcloud `confirmAction()` dialog, and makes a `DELETE` request to `/apps/dctistafftimekeepingapp/activities/delete-all` which deletes all the activities from the database.
    - `navigateToDownload()` and `navigateToUpload()` are used to emit the `'goToDownload'` event and `'goToUpload'` event, respectively.
- The **`<template>`** section of this file includes the entire main layout of the page consisting of the following child components:
    - `<CalendarHeader />`: responsible for rendering the calendar header which includes the month and year dropdown menus, the week selector (which displays the current selected week range), the navigation buttons (**Prev week**, **Today**, **Next week**), the live week/month worked-vs-normed hours pills, and the action buttons (**Reset**, **Add Activity**, **Back**, **Next**). The parent component sends the props necessary for handling the current selected time states (`currentMonth`, `currentYear`, `safeSelectedWeekIndex`), hours metrics (`weekWorkedHours`, `weekNormedHours`, `monthWorkedHours`, `monthNormedHours`), and the options for the dropdowns provided by `useCalendarState()` (`monthOptions`, `yearOptions`, `weekOptions`, `selectedWeek`). The child component emits the events `@resetCalendar` and `@openAddModal` for the parent component to delete the activities and open the respective `NewModal`; `@changeMonth`, `@changeYear`, `@changeWeek`, `@shiftWeek`, and `@goToToday` to update the calendar view; and `@goToDownload` and `@goToUpload` for switching between views and calling the respective handlers which emit the event to `App.vue`.
    - `<CalendarGrid />` is the grid of the calendar and the parent component sends `calendarDays` and `timeSlots` as props and listens to `@openAddModal`, `@courseClick` and `@courseDelete` events to handle the event of the user clicking on an empty slot, editing an activity by clicking on its card and deleting an activity by clicking on the delete button on its card; `@dragStart`, `@dragEnd`, `@drop` and `@resizeStart` all control the movement of the activity cards and those events are handled by functions from `useActivityInteraction.ts` which is discussed above.
    - `<NewModal />` is the modal used for adding or editing activities; the prop `show` is a boolean that controls the visibility of the modal, `newActivity` is the object that holds the data of the activity to be added or edited (by using `v-model` the variable stays consistent in both parent and child component), `editingCourse` lets the modal know if it's going to be in adding mode or editing mode, and `isSaving` is a boolean that controls the disabled state of the buttons (it's `true` when the user clicks "Save", `false` otherwise); when the user clicks the "Save" button in the modal, the `@save` event is emitted which calls `persistActivity` (and `@close` calls `closeAddModal`).
    - `<EditScopeModal />` is the modal from which the user selects if any change made to the calendar should be for the current week only or for all weeks. `courseToDelete` prop indicates if the modal was opened by a delete action (to adapt the displayed text) and the events `@confirm` and `@cancel` call their respective handlers `confirmEditScope()` and `cancelEditScope()`.
    - Lastly, the template contains the overlay window which is active only when `isImporting` is `true` to show the loading screen when importing the activities from the previous step, as it can take a few seconds until the database is updated and the calendar view renders the activity cards.
- The **`<style>`** section contains theme-adaptive styling for the modals and the calendar container using Nextcloud CSS variables (`--color-main-background`, `--color-main-text`, `--color-border`).

### [src/components/TimetableView/CalendarHeader.vue](../src/components/TimetableView/CalendarHeader.vue)
- This component is responsible for rendering the header of the calendar. It displays the month and year dropdown menus, the week selector, the week navigation buttons (**Prev week**, **Today**, **Next week**), compact Week/Month hours summary pills, and the **Reset** / action buttons.
- It receives the following `props` from the parent `TimetableView` component:
```ts
const props = defineProps<{
    user: string // the user whose timetable is being displayed
    currentMonth: number // the current month (0-11)
    currentYear: number // the current year (YYYY)
    safeSelectedWeekIndex: number // the index of the currently selected week in the weekOptions array
    monthOptions: Array<{label: string, value: number}> // array of available months
    yearOptions: number[] // array of available years
    weekOptions: Array<{start: Date, end: Date, label: string}> // array of available weeks (start and end dates, and a label)
    selectedWeek: {start: Date, end: Date, label: string} | null // the currently selected week object
    weekWorkedHours: number // logged worked hours in the selected week
    weekNormedHours: number // statutory normed hours in the selected week (excluding holidays)
    monthWorkedHours: number // logged worked hours across the selected month
    monthNormedHours: number // statutory normed hours across the selected month (excluding holidays)
}>()
```
- It emits the following `events` to the parent `TimetableView` component:
```ts
const emit = defineEmits([
    'resetCalendar', // resets the calendar to its initial state
    'openAddModal', // opens the add modal
    'goToDownload', // navigates to the download page
    'goToUpload', // navigates to the upload page
    'changeMonth', // changes the current month
    'changeYear', // changes the current year
    'changeWeek', // changes the current week
    'shiftWeek', // shifts the current week by a specified number of weeks
    'goToToday' // jumps directly to today's week
])
```
- The **`<template>`** section of this file is split into two individual rows:
    - The top row (first `<div>`) contains the title and buttons for actions:
        - The left part (`<div :class="$style.header">`) displays the title of the section, current logged-in user (falling back to `'Authenticated user'`), and an info message about how to use the calendar view
        - The right part (`<div :class="$style.headerActions">`) contains natively styled Nextcloud buttons for "Reset" (which emits the `'resetCalendar'` event), "Add Activity" (which emits the `'openAddModal'` event), "Back" (which emits the `'goToUpload'` event) and "Next" (which emits the `'goToDownload'` event).
    - The bottom row (second `<div :class="$style.periodBar">`) contains the dropdown menu for the month and year, the week selector, navigation buttons, and the compact summary area kept on a single horizontal strip on desktop (`flex-wrap: nowrap` with a `@media (max-width: 900px)` wrap fallback so it stays compact even when the Nextcloud sidebar is open):
        - Every dropdown selector uses the value transmitted through the props (ex. `:value="currentMonth"`) and listens for changes through `@change`, emitting the chosen option event to the parent component (ex. `$emit('changeMonth', $event)`).
        - The navigation buttons allow switching between weeks continuously across month and year boundaries (`@click="$emit('shiftWeek', -1)"`, `@click="$emit('goToToday')"`, `@click="$emit('shiftWeek', 1)"`).
        - On the right part, the current selected month, year, week, and live Week/Month hours pills are displayed:
            ```html
                <div :class="$style.periodSummary">
                    <div :class="$style.periodTitleRow">
                        <strong>{{ monthNames[currentMonth] }} {{ currentYear }}</strong>
                        <span v-if="selectedWeek">Week {{ safeSelectedWeekIndex + 1 }}: {{ selectedWeek.label }}</span>
                    </div>
                    <div :class="$style.hoursBadgesRow">
                        <span :class="$style.hoursPill">
                            Week: <strong>{{ weekWorkedHours }}</strong> / {{ weekNormedHours }} h
                        </span>
                        <span :class="$style.hoursPill">
                            Month: <strong>{{ monthWorkedHours }}</strong> / {{ monthNormedHours }} h
                        </span>
                    </div>
                </div>
            ```
- The **`<style>`** section uses a flexible layout (`display: flex`) with edge alignment, ensuring a clean appearance and full adaptability to various screen sizes. The integration of colors and rounded borders is done using native Nextcloud CSS variables (`--color-border`, `--color-background-dark`, `--color-background-hover`, `--color-main-text`), maintaining a visual theme that integrates cleanly with both Nextcloud Light and Dark themes.

### [src/components/TimetableView/CalendarGrid.vue](../src/components/TimetableView/CalendarGrid.vue)
- This is the component responsible for the rendering of the calendar table grid and for listening for all the events related to the user interaction with the calendar grid. It is a child component of `TimetableView` and it receives the following `props` from it:
```ts
const props = defineProps<{
    calendarDays: Array<any> // array of objects representing the days of the week
    timeSlots: string[] // array of strings representing the time slots
    getCourseAtSlot: (day: string, time: string) => Course | undefined // function that returns the course at a given day and time
}>()
```
- It emits the following events to the parent `TimetableView` component:
```ts
const emit = defineEmits([
    'openAddModal', // emitted when a cell is clicked to open the add modal
    'courseClick', // emitted when a course card is clicked
    'courseDelete', // emitted when a course card is deleted
    'dragStart', // emitted when a course card is dragged
    'dragEnd', // emitted when a course card is dropped
    'drop', // emitted when a course card is dropped
    'resizeStart' // emitted when a course card is resized
])
```
- The `hoveredCell` ref stores over which cell (day + hour) the mouse cursor is hovering over. The default value is `null`.
- `getCardStyle()` is a helper function which directly calculates the height and theme-safe colors of each activity based on its data (using a translucent color tint layered via `linear-gradient` over `var(--color-main-background)` so cards remain solid and readable in both Nextcloud Light and Dark themes without letting grid borders bleed through).
    ```ts
    function getCardStyle(course: Course) {
        const duration = course.duration_hours || 1
        const colors = activityColors[course.type] || ...
        return {
            position: 'absolute' as const,
            top: '0', left: '0', right: '0',
            height: `calc(${duration * 100}% + ${duration - 1}px)`, // Multiplies the height of the card by the duration of the activity in hours
            backgroundColor: 'var(--color-main-background, #ffffff)',
            backgroundImage: `linear-gradient(${colors.bg}, ${colors.bg})`,
            borderLeft: `4px solid ${colors.border}`,
            ...
        }
    }
    ```
    - If an activity has a duration of 2 hours (`duration = 2`), the height will be `calc(200% + 1px)`. This means that the card will take up two full hours of the grid (100% of one hour + 100% of the next hour) and an additional pixel of height. The `+ ${duration - 1}px` part is used to account for the borders between the cells. Since there is one border between each cell, an activity that spans `n` cells will have `n - 1` borders. For example, an activity that spans 2 cells will have 1 border, an activity that spans 3 cells will have 2 borders, and so on. The `+ ${duration - 1}px` ensures that the card spans the correct number of cells.
    - The `colors` variable is an object that stores the background color and border color for each activity type. The `activityColors` object is imported from the `../constants/activities.ts` file.
    - `onDragStart(event: DragEvent, course: Course)`: Emits the `dragStart` event when a course card is dragged.
    - `onDrop(event: DragEvent, dayKey: string, time: string)`: Emits the `drop` event when a course card is dropped.
- The **`<template>`** section builds the calendar using a HTML `<table>` element.
    - The header `<thead>` element displays on the first column the title "Hour \ Day" followed by a column for each day of `calendarDays` (iterating through this list using a `v-for` loop: ` v-for="day in calendarDays"`). If a day is a holiday (`v-if="day.isHoliday"`) it displays the text "(Holiday)" in red (using the native Nextcloud CSS variable: `var(--color-error, #e9322d)`).
    - In the body of the table,  `v-for="time in timeSlots"` iterates through the time slots (the rows of the table). On every row (`<tr>`):
        - The first cell displays the text of the time: `<td :class="$style.timeLabel">{{ time }}</td>`
        - The next cells represent the intersection between day (`v-for="day in calendarDays"`) and `time`. They use CSS Vue dynamic class binding to apply different styles, especially the cell highlighting at hover `hoveredCell === day.key + time && day.isValid ? $style.calendarCellHovered : ''` (if the `hoveredCell` corresponds with the `day` of the current cell and `time` and the `day` is not a holiday or is in the current month then apply `$style.calendarCellHovered` class, otherwise leave it be). It also applies the `$style.disabledCell` style if the `day` is not valid (`!day.isValid`). If a cell which `isValid` (meaning it is not a holiday and is part of the current month) and is clicked, the `@openAddModal` event is triggered to add or edit an activity in that cell. On `@mouseenter` and `@mouseleave` events the `hoveredCell` variable is updated with the value of the `day.key + time` string (forming an identifier for the cell) or `null`, respectively.
        - This sets up the cell to be able to receive activity cards when being dragged and dropped (canceling the browser's default behavior with `.prevent`) and intercepts the exact moment when the user drops the click on the mouse above the cell (`@drop`), emitting the event which triggers the discussed above `onDrop` function from `useActivityInteraction.ts`:
        ```html
        @dragenter.prevent="day.isValid ? (hoveredCell = day.key + time) : null"
        @dragover.prevent
        @drop="day.isValid ? onDrop($event, day.key, time) : null; hoveredCell = null"
        ```
        - The activity cards are rendered inside each cell in the table using `v-for="course in [getCourseAtSlot(day.key, time)]"`. `:key="day.key + time + 'wrapper'"` is used to ensure that each card has a unique key and can be properly tracked by Vue's reactivity system. If `getCourseAtSlot(day.key, time)` returns an activity, an absolute `<div>` is instantiated over the cell:
            - The drag and drop is handled by HTML, using the attribute `draggable="true"` abd emits `@dragstart="onDragStart($event, course); hoveredCell = null"` when the user starts dragging the cell. The style is provided by `:style="getCardStyle(course)"` (the `getCardStyle` function is discussed above).
            - The delete button (`.deleteBtn`) is represented by a red round `<button type="button">` that, when clicked, emits the `courseDelete` event with the object of the course that needs to be deleted:
            ```html
            <button
                type="button"
                :class="$style.deleteBtn"
                aria-label="Delete activity"
                @click.stop="$emit('courseDelete', course, $event)">
                &times;
            </button>
            ```
            - The button becomes visible when hovering the mouse above the card or moving keyboard focus into it. 
            - The upper and lower resize handler bars:
            ```html
            <div
                :class="$style.resizeHandleTop"
                @mousedown.prevent.stop="$emit('resizeStart', course, $event, 'top')"
            ></div>
            ...
            <div
                :class="$style.resizeHandle"
                @mousedown.prevent.stop="$emit('resizeStart', course, $event, 'bottom')"
            ></div>
            ```
            - Each handle is an invisible `<div>` element that is positioned at the top and bottom of the activity card, respectively. They appear as thin, semi-transparent horizontal bars at the top and bottom edges of the card. They emit the `resizeStart` event with the object of the course that needs to be resized and the type of the handle (`'top'` or `'bottom'`) when the user clicks on the handle.
            - The activity info is displayed on each card with `<span>` tags.
- The **`<style>`** section uses CSS Modules and Nextcloud theme variables (`var(--color-main-background)`, `var(--color-background-hover)`, `var(--color-background-dark)`, `var(--color-border)`, `var(--color-main-text)`, `var(--color-text-lighter)`) to isolate styles and integrate cleanly with both Light and Dark themes:
    - All classes use CSS modules to prevent global styling conflicts.
    - Each empty cell has a fixed height of `80px` (which, with the `1px` border, yields the total height of `81px` used in the drag resize calculations of the composable).
    - Non-working days or days from other months are visually hatched using a `45-degree` repeating linear gradient over `var(--color-background-dark)` and have a `not-allowed` cursor.
    - The resize handles are transparent (`background-color: transparent`), but when hovered (`:hover`), they turn blue (`var(--color-primary-element)`) and change the cursor to a vertical resize arrow (`cursor: ns-resize`), providing excellent visual feedback.

- **Drag & Drop Flow:**
```mermaid
graph TD
    %% Drag and Drop flow
    subgraph DragAndDrop ["Drag and Drop Interaction Flow"]
        StartDrag["onDragStart(event, course)"] --> SetState1["draggedCourse = course<br/>event.dataTransfer.effectAllowed = 'move'"]
        
        SetState1 --> UserHovers["User drags over empty grid cell"]
        UserHovers --> DragEnter["@dragenter.prevent"]
        DragEnter --> UpdateHover["hoveredCell = day.key + time"]
        
        UserHovers --> DropAction["@drop (onDrop)"]
        DropAction --> CheckDragged{"Is draggedCourse set?"}
        
        CheckDragged -- No --> ExitDrop["Exit drop operation"]
        CheckDragged -- Yes --> CalcNewTime["Calculate target startHourNum<br/>Calculate endHourNum = startHourNum + duration<br/>Bound endHourNum <= 22"]
        
        CalcNewTime --> OverlapCheck{"checkOverlap(newDay, startH, endH, course)?"}
        
        OverlapCheck -- Yes (True) --> AlertOverlap["Show warning toast (showWarningToast)<br/>Reset draggedCourse = null"]
        OverlapCheck -- No (False) --> UpdateCourse["Update course properties:<br/>course.day = newDay<br/>course.start_time = newTime<br/>course.end_time = calculatedEndTime<br/>course.duration_hours = duration"]
        
        UpdateCourse --> TriggerScope["triggerEditScope(course)<br/>(Opens EditScopeModal to choose current week vs all weeks)"]
        TriggerScope --> ResetDragState["draggedCourse = null"]
    end
```

- **Resizing Flow:**
```mermaid
graph TD
    %% Resizing flow
    subgraph Resizing ["Resizing Interaction Flow"]
        InitResize["initResize(course, event, direction)"] --> SetResizeState["isResizing = true<br/>resizingCourse = course<br/>startY = event.clientY<br/>initialDuration = course.duration_hours<br/>resizeDirection = direction ('top' or 'bottom')<br/>initialStartTimeHour = course start hour"]
        
        SetResizeState --> AddListeners["Add window listeners:<br/>window.mousemove -> onMouseMove<br/>window.mouseup -> onMouseUp"]
        
        AddListeners --> DraggingMouse["User drags resize handle (mouse moves)"]
        
        DraggingMouse --> MoveHandler["onMouseMove(event)"]
        
        MoveHandler --> CalcDelta["wasResized = true (prevents click modal)<br/>deltaY = currentY - startY<br/>hoursAdded = Math.round(deltaY / 81)"]
        
        CalcDelta --> CheckDirection{"resizeDirection?"}
        
        CheckDirection -- bottom --> ResizeBottom["newDuration = initialDuration + hoursAdded (min 1)<br/>endH = startH + newDuration (max 22)"]
        ResizeBottom --> OverlapBottom{"checkOverlap(day, startH, endH)?"}
        OverlapBottom -- No --> UpdateBottom["Update duration and end_time of resizingCourse"]
        OverlapBottom -- Yes --> IgnoreBottom["No update (prevent overlap)"]
        
        CheckDirection -- top --> ResizeTop["newDuration = initialDuration - hoursAdded (min 1)<br/>newStart = startH + hoursAdded (min 8)"]
        ResizeTop --> OverlapTop{"checkOverlap(day, newStart, endH)?"}
        OverlapTop -- No --> UpdateTop["Update duration and start_time of resizingCourse"]
        OverlapTop -- Yes --> IgnoreTop["No update (prevent overlap)"]
        
        UpdateBottom --> MouseUpAction["User releases mouse click"]
        UpdateTop --> MouseUpAction
        IgnoreBottom --> MouseUpAction
        IgnoreTop --> MouseUpAction
        
        MouseUpAction --> MouseUpHandler["onMouseUp(event)"]
        
        MouseUpHandler --> CleanupResize["isResizing = false<br/>Remove window mousemove & mouseup listeners<br/>Format final course.end_time"]
        
        CleanupResize --> TriggerScopeResize["triggerEditScope(course)<br/>resizingCourse = null"]
        
        TriggerScopeResize --> DelayReset["setTimeout: reset wasResized = false (after 50ms)"]
    end
```

### [src/components/TimetableView/NewModal.vue](../src/components/TimetableView/NewModal.vue)
- This is a modal used to add or edit an activity in the calendar.
- The **`<script>`** section consists of the following elements:
    - The `props` declared here are:
        ```ts
        const props = defineProps<{
            show: boolean, // determines if the modal is visible
            editingCourse: boolean, // determines if we are editing an existing course (edit mode or not)
            activity: Partial<Course>, // the course to be edited or a new course
            selectedEditScope: string, // the scope of the edit: current week or all weeks
            validDaysForCurrentWeek: string[], // the valid days for the current week
            isSaving?: boolean // determines if the course is being saved
        }>()
        ```
    - The events emitted by this child component to the parent `TimetableView` component are:
        - `update:activity`: Updates the activity object
        - `update:selectedEditScope`: Updates the selected edit scope
        - `save`: Saves the activity
        - `close`: Closes the modal
        - `delete`: Requests deletion of the edited activity
    - `nameInputRef`: template ref (`ref<HTMLInputElement | null>(null)`) used to automatically focus the Activity Name input via `nextTick()` when the modal opens.
    - The `activity` variable keeps track of the currently edited activity in the modal and uses `computed` with `get` and `set` to implement two-way binding with the parent component's `activity` prop, sending the `update:activity` event to the parent component whenever the activity is updated.
    - The `updateScope` function is used to update the selected edit scope and emit the `update:selectedEditScope` event to the parent component.
    - `recalculateDuration()` is triggered each time the start hour or end hour is changed, to automatically update the duration hours field in the modal.
    - `handleKeyDown(event: KeyboardEvent)` closes the modal when `Escape` is pressed (unless `props.isSaving` is true), registered on `window` whenever `props.show` becomes active and cleaned up on `onBeforeUnmount`.
- The **`<template>`** section consists of the following structure:
    - The modal overlay (`role="dialog"`, `aria-modal="true"`, `aria-labelledby="new-modal-title"`, `@click.self="!isSaving ? $emit('close') : null"`) is rendered on the screen based on the `show` state variable (`v-if="show"`).
    - The header of the modal is either "Add Activity" or "Edit Activity" based on the `editingCourse` prop: `{{ editingCourse ? 'Edit Activity' : 'Add Activity' }}`.
    - A segmented scope selector uses accessible `<div role="button" tabindex="0">` elements (so Nextcloud's global `.button` styles do not override the custom split-segment look, while supporting Enter/Space keyboard activation) to choose between "Apply to current week only" and "Apply to all weeks". This selector uses `selectedEditScope` to apply `$style.scopeOptionActive` and triggers `updateScope()`.
    - The form itself wraps the fields in `<form @submit.prevent="!isSaving && $emit('save')">` (allowing `Enter` submission) with `<input>` and `<select>` elements bound to the `activity` object using `v-model`. Each input field also has a `<label>` and placeholder for better user experience.
    - The "Save" button shows the text 'Saving...' if the `isSaving` prop is true, otherwise it shows the text 'Save'.
- The **`<style>`** section uses CSS modules and Nextcloud integration:
    - CSS Modules (`<style module>`): All CSS classes are scoped and accessed in the template via `$style.className`. This prevents style collisions with other components.
    - Nextcloud CSS Variables: Core colors and styles (`var(--color-main-background)`, `var(--color-background-hover)`, `var(--color-background-dark)`, `var(--color-primary-element)`, `var(--color-primary-element-text)`, `var(--color-border)`, `var(--color-main-text)`) are inherited from the Nextcloud theme so the modal works seamlessly in both Light and Dark modes.

### [src/components/TimetableView/EditScopeModal.vue](../src/components/TimetableView/EditScopeModal.vue)
- This is a modal used to select the scope of an edit or deletion operation on activities (when an activity is moved with drag-and-drop or resized, edited/deleted).
- The **`<script>`** section consists of the following elements:
    - The `props` declared here are:
        ```ts
        const props = defineProps<{
            show: boolean, // determines whether the modal is visible
            courseToDelete: boolean, // determines whether the modal is used for deletion or editing
            isSaving?: boolean // determines if the course is being saved
        }>()
        ```
    - The events emitted by this child component to the parent `TimetableView` component are:
        - `confirm`: Confirms the edit scope
        - `cancel`: Cancels the edit scope
    - `primaryBtnRef`: template ref (`ref<HTMLButtonElement | null>(null)`) that focuses the primary scope button via `nextTick()` when the modal opens, paired with a `handleKeyDown` window listener so `Escape` emits `'cancel'` when not saving.
    - The `confirm` event is emitted with the selected scope as a string: `'current'` or `'all'`. The modal can be dismissed by clicking on either of the two buttons in the modal, using the `emit('confirm', 'current')` or `emit('confirm', 'all')` calls.
    - The `cancel` event is emitted when the user cancels the edit scope operation.
- The **`<template>`** section consists of the following structure:
    - The modal overlay (`role="dialog"`, `aria-modal="true"`, `aria-labelledby="edit-scope-modal-title"`, `@click.self="!isSaving ? $emit('cancel') : null"`) is rendered on the screen based on the `show` state variable (`v-if="show"`).
    - The header of the modal is either "Delete Scope" or "Apply Edit Scope" based on the `courseToDelete` prop: `{{ courseToDelete ? 'Delete Scope' : 'Apply Edit Scope' }}`.
    - Two scope options are presented to the user in the form of two `<button>` elements:
        ```html
        <div :class="$style.scopeChoices">
            <!-- scope action buttons -->
            <!-- primary button for current week scope -->
            <button
                ref="primaryBtnRef"
                type="button"
                class="button primary"
                :disabled="isSaving"
                @click="$emit('confirm', 'current')">
                {{ isSaving ? 'Applying...' : 'Apply to current week only' }}
            </button>
            <!-- secondary button for all weeks scope -->
            <button
                type="button"
                :class="courseToDelete ? 'button error' : 'button'"
                :disabled="isSaving"
                @click="$emit('confirm', 'all')">
                {{ isSaving ? 'Applying...' : 'Apply to all weeks' }}
            </button>
        </div>
        ```
    - A "Back" button allows the user to return to the previous step, emitting the `cancel` event when clicked.
- The **`<style>`** section uses CSS modules and Nextcloud integration:
    - `:class="$style.className"` ensures localized styles are scoped and unique to this component.
    - The `.scopeChoices` class uses Flexbox with `flex-wrap: wrap` and buttons that have `flex: 1` and a minimum width of `180px`. This allows buttons to sit side-by-side on larger screens and stack vertically on narrow screens.
    - Inherits the native Nextcloud look and feel in both Light and Dark themes by utilizing global CSS variables (`var(--color-main-background)`, `var(--color-main-text)`, `var(--color-text-lighter)`, `var(--color-border)`).

## [src/views/DocumentDownload.vue](../src/views/DocumentDownload.vue)
This is the third main component which represents the view of the app where the users can customize and download their timekeeping documents based on the previous calendar.
- The **`<script>`** section consists of the following imports of the child components, utilities, and Axios/router helpers used to display and power the sections of the view:
    ```typescript
    import axios from '@nextcloud/axios'
    import { generateUrl } from '@nextcloud/router'
    import { sanitizeDisplayName } from '../utils/activityUtils'
    import { getWorkingDaysCount } from '../utils/dateUtils'
    import { showErrorToast, showSuccessToast, showWarningToast } from '../utils/toastUtils'
    import DocumentSettings from '../components/DocumentDownload/DocumentSettings.vue' // import the DocumentSettings component, it handles the selection of the user, month, year, academic rank, CRT number, and optional Catholic holidays

    import LeavePeriods from '../components/DocumentDownload/LeavePeriods.vue' // import the LeavePeriods component, it handles the selection of leave periods

    import DocumentDownloadHeader from '../components/DocumentDownload/DocumentDownloadHeader.vue' // import the DocumentDownloadHeader component, it handles the header of the page

    import DocumentDownloadCards from '../components/DocumentDownload/DocumentDownloadCards.vue' // import the DocumentDownloadCards component, it handles the download cards

    import DocumentObservations from '../components/DocumentDownload/DocumentObservations.vue' // import the DocumentObservations component, it handles the observations

    import AppFooter from '../components/DocumentDownload/AppFooter.vue' // import the AppFooter component, it handles the footer of the page
    ```
    - Also, the following `props` are declared which arrive from the parent `App.vue` component:
        - `user`: The sanitized display name of the user
        - `userUid`: Internal Nextcloud/AD UID used solely to key persisted settings in `localStorage` per user (never shown as a name)
        - `month`: The selected month of the year (the same one from the calendar view)
        - `year`: The selected year of the month (the same one from the calendar view)
    - This parent component emits `'goToView'` when the user clicks on the "Back" button (navigating back to the calendar view) and `'update:month'` / `'update:year'` to keep month and year edits synchronized with `App.vue`.
    - The following refs and helpers are declared in this component:
        - `selectedMonth` and `selectedYear` are initialized from the values received from the `props` and keep track of the month and year for which the document is being generated; they are in `watch` blocks because the user can go back to the calendar view anytime and change the selected values, not only from the current view
        - `documentUserName` keeps track of the name that the user wants to put on the document, initialized via `sanitizeDisplayName(props.user, props.userUid)` and updated in a `watch` block whenever `props.user` changes without overwriting non-UUID custom edits
        - `rankOptions` is an array of objects that holds the rank options for the user (they can select `'Other... (Altul...)'` and the app will allow them to write a custom rank)
        - `selectedRank` and `customRank` are used to keep track of the selected rank and custom rank (if any)
        - `finalRank` holds the final rank that is sent to the generation and downloading of the documents (if "Other" has been selected for the rank, it uses the manually typed text in `customRank`)
        - `crtNumber` keeps track of the CRT number of the document
        - `includeCatholicEaster` is a boolean ref (default `false`) controlling whether Catholic Easter and Pentecost holidays should be treated as statutory free days on the generated sheets
        - `isDownloadingAnnex` and `isDownloadingMonthly` track active Axios export requests so the download cards display `"Generating Excel..."` and prevent duplicate clicks
        - `monthNames` and `monthOptions` are used to display the month names in the document
        - `yearOptions` computes a list of years for the user to generate the documents from. The list includes up to 5 years before and after the active year (plus `currentYearNum` / `selectedYear` if outside that window), all clamped within `[2000, 2100]`.
        - `observations` is a list of strings where the user can input any text for the observations section of each of the timekeeping documents.
        - `leavePeriods` is a list of `{ start: '', end: '' }` objects representing the leave periods that populate the `Concedii Cd` summary table on the `Zile_libere+CO` sheet of the Monthly Timesheet workbook.
        - `loadPersistedSettings()` & `savePersistedSettings()` persist `documentUserName`, `selectedRank`, `customRank`, `crtNumber`, and `includeCatholicEaster` in browser `localStorage` scoped by `settingsStorageKey` (using `props.userUid`).
    - `downloadDocumentBlob(url, fallbackFilename, kind)` executes an asynchronous `axios.get(url, { responseType: 'blob' })`, extracts any sanitized filename via `extractFilenameFromHeader()`, triggers an in-browser object-URL download, decodes any backend error payload via `parseBlobErrorMessage()`, and notifies the user with `showSuccessToast()` / `showErrorToast()`.
    - `downloadAnnex()` builds query parameters (`month`, `year`, `userName`, `academicRank`, `crtNumber`, `catholicEaster`, and non-empty `observations`) using `URLSearchParams` and passes `generateUrl('/apps/dctistafftimekeepingapp/download/annex') + '?' + params.toString()` to `downloadDocumentBlob(...)`.
    - `downloadMonthlyTimesheet()` works the same way, additionally validating `leavePeriods` client-side (warning via `showWarningToast()` if any interval is invalid or incomplete, using `getWorkingDaysCount()` to disallow inverted ranges) and passing `catholicEaster`, valid `leavePeriods`, and `observations` to `generateUrl('/apps/dctistafftimekeepingapp/download/monthly-timesheet') + '?' + params.toString()`.
    - `navigateToView()` emits the `"goToView"` event when the user presses the "Back" button.
- The **`<template>`** section consists of the child components which create the whole view. Each of them has their respective one-way (`:`) and two-way (`v-model`) bindings to the parent component's data. The order in which they are rendered is:
    - `<DocumentDownloadHeader>`: The header of the document download page.
    - `<DocumentDownloadCards>`: The download cards for triggering the annex and monthly timesheet downloads (with loading states).
    - `<DocumentSettings>`: The settings form for modifying username, academic rank, month, year, CRT number, and optional Catholic Easter/Pentecost holiday toggle.
    - `<LeavePeriods>`: The form to add/edit leave periods (for the `Concedii Cd` summary table on `Zile_libere+CO`) with live working-day validation and total counter.
    - `<DocumentObservations>`: The component to input document observations.
    - `<AppFooter>`: The page footer.
- The **`<style>`** section uses CSS modules and Nextcloud integration:
    - The `.downloadContainer` class styles the main wrapper of the download view.

### [src/components/DocumentDownload/DocumentDownloadHeader.vue](../src/components/DocumentDownload/DocumentDownloadHeader.vue)
- This is the header of the document download page. It displays the title of the page, the currently logged-in user (falling back to `'Authenticated user'`) and a back button.
- The **`<script>`** section consists of the following props and events:
    - `user`: The username/display name of the user received from the parent component
    - `emit`: The `goToView` event when the user presses the "Back" button
- The **`<template>`** section consists of the following elements:
    - `<h2>`: The title of the page
    - `<p>`: The user's display name (`<p>User: <strong>{{ props.user || 'Authenticated user' }}</strong></p>`)
    - `<p>`: Informational text
    - `<button>`: The back button that emits the `'goToView'` event when clicked
- The **`<style>`** section uses CSS modules and Nextcloud integration (`var(--color-text-lighter)`):
    - The `.header` class styles the header of the download view.

### [src/components/DocumentDownload/DocumentDownloadCards.vue](../src/components/DocumentDownload/DocumentDownloadCards.vue)
- This component is used to display the download cards for the document download page, importing crisp SVG icons (`FileDocumentOutlineIcon`, `FileTableOutlineIcon`) from `vue-material-design-icons`.
- The **`<script>`** section consists of the following props and events:
    - `isDownloadingAnnex` & `isDownloadingMonthly`: optional boolean flags controlling button disabled state and `"Generating Excel..."` feedback during active downloads.
    - `downloadAnnex`: Emitted when the "Timesheet Annex" card download button is clicked.
    - `downloadMonthlyTimesheet`: Emitted when the "Monthly Timesheet" card download button is clicked.
- The **`<template>`** section consists of the following elements:
    - `.cardsWrapper`: The flex container for the cards.
    - `.docCard`: The individual card container for each document type, displaying an SVG icon inside `.docIcon`, title, description, and a download button.
- The **`<style>`** section uses CSS modules:
    - The `.cardsWrapper` class styles the container with flexbox, wrapping, and spacing.
    - The `.docCard` class styles the card design, matching Nextcloud variables (border, border-radius, `--color-main-background`, `--color-background-hover`, `--color-text-lighter`, padding, etc.) for Light and Dark themes.
    - The `.docIcon` class styles the document SVG icon container (`var(--color-primary-element)`).

### [src/components/DocumentDownload/DocumentSettings.vue](../src/components/DocumentDownload/DocumentSettings.vue)
- This component is used to manage the settings of the generated document, handling inputs for the user's name, academic rank, custom rank (if applicable), CRT number, month, year, and optional Catholic Easter/Pentecost public holidays checkbox.
- The **`<script>`** section uses Vue's `<script setup>` with TypeScript:
    - It defines `props` to receive current document configuration values (`documentUserName`, `selectedRank`, `customRank`, `crtNumber`, `selectedMonth`, `selectedYear`, and `includeCatholicEaster`) along with options arrays for select fields.
    - It defines `emits` with `update:` prefixes (`update:documentUserName`, `update:includeCatholicEaster`, etc.) to support two-way bindings.
    - It establishes two-way computed properties (`internalUserName`, `internalSelectedRank`, `internalCustomRank`, `internalCrtNumber`, `internalSelectedMonth`, `internalSelectedYear`, and `internalIncludeCatholicEaster`) to intercept read and write operations, automatically emitting updates to the parent component.
- The **`<template>`** section structures the settings form in a flex layout:
    - Provides text input fields for the name on the document and CRT number.
    - Displays a dropdown select for the academic rank. If `'other'` is chosen, a text input for a custom academic rank is conditionally rendered via `v-if`.
    - Offers dropdown selectors for month and year options.
    - Renders the `.checkboxRow` control with `<input type="checkbox" v-model="internalIncludeCatholicEaster">` allowing users to optionally include Catholic Easter and Pentecost holidays.
- The **`<style>`** section defines modular classes using CSS Modules:
    - `.settingsSection` creates a styled container card matching Nextcloud border and background colors (`var(--color-border)`, `var(--color-main-background)`, `var(--color-main-text)`).
    - `.settingsFlex` manages the layout with a wrapping flex grid and constant spacing (`gap: 24px`).
    - `.periodGroup` stacks input fields and their labels vertically.
    - `.periodLabel` styles label tags with bold text.
    - `.periodInput` applies customized input styles that adapt to Nextcloud's active theme and dark mode settings.

### [src/components/DocumentDownload/LeavePeriods.vue](../src/components/DocumentDownload/LeavePeriods.vue)
- This component is used to manage the leave periods of the user, allowing them to dynamically add or delete leave start and end dates with live client-side validation and working-day calculation.
- The **`<script>`** section uses Vue's `<script setup>` with TypeScript:
    - It defines `props` to receive the array of leave periods (`leavePeriods`) and the optional `includeCatholicEaster` flag.
    - It defines `emits` to propagate updates to the `leavePeriods` property.
    - It creates the `internalLeavePeriods` two-way computed property to synchronize updates with the parent.
    - `evaluateLeave(leave)` uses `getWorkingDaysCount()` from `dateUtils.ts` to return a live status (`'empty'`, `'incomplete'`, `'invalid'`, or `'valid'`), the computed working-day count (excluding weekends and active public holidays), and a human-readable validation message for each row; `totalValidLeaveDays` sums working days across all valid rows and `validLeavePeriodCount` tracks how many valid rows exist.
    - It provides functions `addLeavePeriod()` and `removeLeavePeriod(index)` to append or delete entries from the leave periods list.
- The **`<template>`** section explains that entered dates populate only the `Concedii Cd` summary table on the `Zile_libere+CO` sheet of the Monthly Timesheet, shows the `.totalDaysPill` summary only when `validLeavePeriodCount > 1` (avoiding redundancy for a single leave period), loops through the leave periods rendering inputs for start and end dates, displays inline status badges (`.feedbackValid` / `.feedbackWarning` / `.feedbackError`), and renders remove/add buttons.
- The **`<style>`** section uses CSS Modules and Nextcloud theme variables (`--color-main-background`, `--color-border`, `--color-primary-element`, `--color-warning`, `--color-error`):
    - The `.settingsSection` class styles the container box.
    - The `.periodInput` class styles the date inputs.
    - The `.leaveItem` class defines a flex row configuration for date inputs and the delete button.

### [src/components/DocumentDownload/DocumentObservations.vue](../src/components/DocumentDownload/DocumentObservations.vue)
- This component is used to write additional observations that will appear at the bottom of the generated annex.
- The **`<script>`** section uses Vue's `<script setup>` with TypeScript:
    - It defines `props` to receive the list of observations (`observations`).
    - It defines `emits` to update the observations list.
    - It creates the `internalObservations` two-way computed property for binding.
    - It defines `addObservation()`, `removeObservation(index)`, and `updateObservation(index, event)` to manage list items.
- The **`<template>`** section loops through the observations list, rendering text inputs with individual delete buttons, and a button to add a new observation.
- The **`<style>`** section uses CSS Modules with Light and Dark Nextcloud CSS variables (`--color-main-background`, `--color-border`, `--color-main-text`, `--color-text-lighter`):
    - The `.observationsSection` class styles the container card.
    - The `.observationItem` class sets up a flex container with a gap.
    - The `.observationItem input` class styles the text input fields.

### [src/components/DocumentDownload/AppFooter.vue](../src/components/DocumentDownload/AppFooter.vue)
- This component is used to display developer credits and contact information at the bottom of the page.
- The **`<script>`** section is a placeholder `<script setup>` block with no local variables or logic.
- The **`<template>`** section renders the author's name, email link, and repository links for GitHub and GitLab.
- The **`<style>`** section uses CSS Modules and Nextcloud theme variables (`--color-border`, `--color-text-lighter`, `--color-primary-element`):
    - The `.footerCredits` class centers the text, sets size, and manages padding and spacing at the page bottom.
    - The `.footerCredits a` class styles links with custom hover decorations.

