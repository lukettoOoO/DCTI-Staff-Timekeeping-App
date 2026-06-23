# Frontend (Vue.js)

## Prerequisites

The frontend application is built using **Vue 3** and **TypeScript**, integrating seamlessly into the Nextcloud ecosystem. N

**Prerequisites:**
- Development requires **Node.js** and **npm** (at the current LTS versions, usually declared in the `package.json` file under the `engines` field, for example Node 24 and npm 11).
- It is recommended to use **nvm** (Node Version Manager) to quickly install and switch between the correct Node.js versions using simple commands like `nvm install` or `nvm use`.

**Build Scripts:**
Because code written in Vue, TypeScript, and SCSS cannot be executed directly by the browser, it must be compiled:
- `npm install` - Installs all necessary dependencies.
- `npm run dev` - Compiles the application for the development environment.
- `npm run watch` - Compiles the application and stays active, automatically recompiling every time you save a file (extremely useful during development).
- `npm run build` - Compiles and minifies (compresses) the code for production, optimizing it for end users.
- `npm run sass` / `npm run sass:watch` - Used strictly for compiling style sheets (SCSS to CSS).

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
└── main.ts       # entry point; instantiate Vue and "attach" it to the base Nextcloud page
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

This file contains the API request functions that handle the communication between the frontend and the backend (controllers). All functions use the `@nextcloud/axios` library to make HTTP requests to the Nextcloud server. `@nextcloud/axios` is a customized wrapper around axios which adds extra functionality for Nextcloud applications. It automatically handles the CSRF token validation which would otherwise be required for POST/PUT/DELETE requests, so the developer does not have to bother themselves with security matters. *Axios* is used to automatically make HTTP requests to the backend controllers and also to handle and process JSON responses.
The `generateUrl` function from `@nextcloud/router` is used to generate the correct URL for the Nextcloud API. It receives a relative URL and automatically adds the base URL of the Nextcloud instance, including the app ID. For example, `generateUrl('/activities')` would return `'/index.php/apps/my-app/activities'`.
Each function in this file makes a HTTP request and uses `async` which basically permits code in the function to run asyncronously, meaning that the lines which contain the `await` keyword won't stop the entire frontend code execution and will be frozen, until they receive a response. *An async function declaration creates an AsyncFunction object. Each time when an async function is called, it returns a new Promise which will be resolved with the value returned by the async function, or rejected with an exception uncaught within the async function. Async functions can contain zero or more await expressions. Await expressions make promise-returning functions behave as though they're synchronous by suspending execution until the returned promise is fulfilled or rejected. The resolved value of the promise is treated as the return value of the await expression. Use of async and await enables the use of ordinary try / catch blocks around asynchronous code* (https://developer.mozilla.org/en-US/docs/Web/JavaScript/Reference/Statements/async_function). Each function header also contains the `export` keyword, which means that the function can be imported and used in other files.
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
Each function returns a response, which contains the data from the axios response. `fetchActivites()`, `saveActivity()`, `saveActivitiesBulk()` returns an array of activities or the saved/modified activities, while `deleteActivityRequest()`, `deleteAllActivitiesRequest()` return a success/failure message and `uploadExcelFile()` returns the parsed activities from the uploaded excel file.
The `uploadExcelFile()` function uses a `FormData` object because standard `JSON` payloads cannot efficiently handle binary data like an Excel `.xlsx` file. By using `FormData` along with the `multipart/form-data` header, the physical file is correctly packaged and sent to the server as a native file upload which can be found by the PHP backend using something like `$uploadedFile = $this->request->getUploadedFile('file');` (Nextcloud handles the `$_FILES` superglobal array automatically using the `IRequest` wrapper library).

### [src/composables/useCalendarState.ts](../src/composables/useCalendarState.ts)
`ref` (reference) is used in Vue to create a reactive variable. Each time the value of a ref changes, the component will re-render to reflect the change. This is useful for keeping the UI in sync with the state of the application.
`computed` is used in Vue to create a computed property. A computed property is a property that is computed from other reactive variables. `computed` will keep the result of its operations cached until one of its reactive dependencies changes, at which point it will re-compute the cached value.

This function is used to handle the calendar state for the app, keeping the calendar on track with the current selected month and week.

`currentMonth` is a ref to the current month.
`currentYear` is a ref to the current year.
`currentWeekIndex` is a ref to the current week index.
`weekOptions` is a computed property that returns an array of week objects for the current month (a month in a year can have 4, 5, 6 weeks, depending on the month and year - this is adapted to the timekeeping document week/month logic).
`safeSelectedWeekIndex` makes sure that the current week index is always within the range of the week options.
`selectedWeek` is a computed property that returns the week object for the current week index (if there is a week object available, otherwise it returns null)
`calendarDays` is a computed property that dynamically generates an array of the 7 days for the currently selected week. For each day, it calculates the exact date, formats it, and determines if it belongs to the currently viewed month (isCurrentMonth) and if it's a weekend or public holiday (isHoliday). Finally, it flags the day as isValid (meaning hours can be logged) strictly if it is both in the current month and not a holiday. To compute this property, several utility functions from [src/utils/dateUtils.ts](../src/utils/dateUtils.ts) are used. A week object has the following structure:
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
`monthOptions` (computed proprety) are the months of the year mapped to an index.
`yearOptions` (computed property) are the years to display in the year dropdown and are calculated using the `currentYear` ref and `Date` methods. It returns an array of 5 years (the current year and 2 before and 2 after). The years are stored in ascending order.
`handleMonthChange`, `handleYearChange`, `handleWeekChange` are functions that respond to the event of selecting different month, year or week values from the dropdowns of the calendar. They handle these events by getting the target element of the event `onst target = event.target as HTMLSelectElement | null` and calculating the new values for `currentMonth`, `currentYear` and `currentWeekIndex` by parsing the value of the target of the event as a `Number` so it can be used as an index. Vue uses `@change` as an event listener in its `<template>` section where the event handler function is specified and the event data is passed as argument to this function.
`watch` works almost in the same way as `computed`, but while `computed` only calculates the new value if it is requested, `watch` calculates the new value no matter if it is needed or not any time its variable changes. `watch` receives as argument the variable it watches and a function to execute when that variable changes; the function receives as argument the new value of the watched variable.
The final return block exposes the reactive state variables, computed properties, and event handler functions so that the importing Vue component can access them and bind them to the HTML template.

### [src/constants/activities.ts](../src/constants/activities.ts)
This file stores all the fixed values that are used in the frontend code throughout the application.
`monthNames` `monthShortNames` `daysOfWeek` are arrays that store the names of the months and days of the week. They are used for rendering the table header of the calendar and labels in the UI. `timeSlots` is used to define until which hour the calendar grid is being rendered (how many rows it has) and `availableHours` is used to define the time intervals that activities can take place in. Each activity sub-category in the calendar has a specific color and border color which is defined in the `activityColors` object. For example, `'Curs'` has a background color of `'#0082c922'` and a border color of `'#0082c9'`. Because each category in the annex has a sub-category in the monthly timekeeping sheet, `activityTypeGroups` maps each sub-category to its parent category.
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
Because some activities have a longer name, `activityTypeLabels` maps each activity to a shorter name. Example: `'Documentare oportunități de finanțare proiecte': 'Documentare oportunități finanțare',`. This is done by using a `Record<string, string>` which is an object that maps keys of type `string` to values of type `string`. The `getActivityTypeLabel(type: string)` returns the shorter activity type name if it exists.

### [src/utils/dateUtils.ts](../src/utils/dateUtils.ts)
This includes all the utility functions of the app related to date calculations for the calendar and other functionalities. It contains multiple helper functions that handle date calculations. Most of these functions use methods from `Date`.
`addDays(date: Date, days: number)` simply adds a specified number of days to a given date. 
`startOfWeek(date: Date)` calculates the Monday of the the week that the date given as argument to the function is; it does this by calculating an offset based on the day index of the week (0-6, where 0 is Sunday), i.e. if the given date is a Monday, the offset will be 0, if it is a Tuesday, the offset will be -1, and so on (it uses the formula `offset = dayIndex === 0 ? -6 : 1 - dayIndex`); the date of the Monday is obtained by subtracting the offset from the given date.
`formatShortDate(date: Date)` formats a date in `dd Mmm` format and `formatLongDate(date: Date)` formats a date in `dd Mmm yyyy` format.
`getWeeksForMonth(year: number, month: number)` returns the weeks for a specific month and year in the form of an array. This is important for the dropdown menu in the calendar from which the user selects the desired week in the selected month. The function first validates the data and calculates `firstDayOfMonth` and `lastDayOfMonth`. It uses `startOfWeek(date: Date)` to calculate the first Monday of the week that the date of `firstDayOfMonth` is in and starts a loop which runs as long as the `currentStart` date is less than or equal to the `lastDayOfMonth` date. In each iteration of the loop, it calculates the end of the current week by adding 6 days to the `currentStart` date. Then, it adjusts the `validStart` and `validEnd` dates to be within the range of the current month (so that only days in the current month are considered for the weeks). Finally, it pushes the week object into the `weeks` array and updates the `currentStart` date to the `currentEnd` date + 1 day to move to the next week. Each week object has the following structure:
```ts
{
    start: currentStart, // start of the current week
    end: currentEnd, // end of the current week
    label: `${formatShortDate(validStart)} - ${formatShortDate(validEnd)}` // label for the current week
}
```
To have a universal identification for each week in a month, which is used by `useCalendarState.ts` but also by the database for example (`week_key`), the week key is computed using the `getWeekKey(year: number, month: number, weekIndex: number)` function, which returns the week key for a given year, month, and week index. It uses `getWeeksForMonth(year: number, month: number)` described above to get all the weeks in the given month, it validates the data, and then it returns the week key for the given week index. The week key is computed using the formula `year-month-weekIndex`.
`getOrthodoxEasterDate(year: number)` calculates the exact date of Orthodox Easter for a given year using Gauss's Easter algorithm. It first computes the date according to the Julian calendar using modulo arithmetic based on the lunar cycle and the solar year. Because the Orthodox Church still uses the Julian calendar for this calculation, the function finally adds 13 days to convert the result into the modern Gregorian calendar date, returning a `Date` object. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm
`getCatholicEasterDate(year: number)` calculates the exact date of Catholic Easter for a given year using the Computus algorithm (also known as the Meeus/Jones/Butcher algorithm) which computes the date directly for the Gregorian calendar. More info here: https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm
Using `isHoliday(date: Date)`, the frontend can check if a date is a holiday or not. This function creates an array of hardcoded known holiday dates that occur every year, in conformity with the legislation in Romania and it first checks if the given date is part of this array. It then uses the `checkEasterHolidays` function to calculate if the given date is part of the Easter holidays. This function also uses the offsets `[-2, 0, 1, 49, 50]` to identify the holiday dates related to the Easter holiday (`-2` for Good Friday, `0` for Easter Sunday, `1` for Easter Monday, `49` for Pentecost Sunday, `50` for Pentecost Monday). It adds these offsets to the Easter date given as parameter and checks if the given date of its parent function (`isHoliday`) matches any of the computed Easter-related holiday dates (it also uses timestamps for more accuracy). The function returns `true` if the date is a holiday, and `false` otherwise. 
The `isValidTargetDay(year: number, month: number, weekIndex: number, dayName: string)` function is used by the calendar to mark days that are not valid for timekeeping in the current month. A day is valid for timekeeping only if it is part of the current month and is not a holiday. It obtains the weeks in the current month using the `getWeeksForMonth()` function and cheks if the week given as parameter is part of the current month. It also checks if the day name given as parametet is valid for timekeeping by looking up its index in `daysOfWeek` and addint that number to the Monday (`week.start`) of the current week. Finally, it validates that this newly computed date strictly belongs to the currently selected month and is not a public holiday. It returns `true` if the day is valid, `false` otherwise.

### [src/utils/courseUtils.ts](../src/utils/courseUtils.ts)
This file contains all the helper functions that involve activity data manipulation. It also includes the `Course` interface that defines the structure of an activity in terms of the frontend:
```ts
interface Course {
    id?: number | string // unique id
    activity: string // name of activity
    staff: string // name of staff that holds the activity
    location: string // location of activity
    type: string // type of activity (sub-category)
    day: string // day of activity
    start_time: string // start time of activity
    end_time: string // end time of activity
    duration_hours: number // duration of activity
    week_key?: string // key to group activities by week (e.g. "YYYY-M-W) - this is the same week key that has been discussed above
    parent_activity_id?: number // id of parent activity
}
```
Two activities are the same if they have the same`parent activity id`. For example, if an activity is part of a recurring series (they all have the same `parent_activity_id`), then if one activity of the recurring series is edited and "All weeks" is selected, then all the activities under the same series will suffer the change. But if "Current week only" is selected and the activity is edited, then only that specific activity will be edited and it will be completely decoupled from the recurring series, having assigned a new `parent_activity_id`.
The `calculateDuration(start?: string, end?: string)` is used to calculate the `duration_hourse` of an activity based on its start and end times expected as parameters in the format `HH:MM`. It validates the data end then it extracts the hours from `start` and `end` parametere (ex. `start.split(':')[0] ?? '0', 10`). Then it calculates the difference between them and it guarantees that returns at least the value `1` in case of failure.
`formatHour(timeString?: string)` is used to get the hour part of a string (`HH`), expecting a string in `HH:MM` format: `timeString.split(':')[0]`.
Because many activity/staff names use diacritical marks, `normalizeText(text: string)` is used to remove them and convert the text to lowercase. It decomposes the special unicode characters in the string using `normalize("NFD")` and replaces the extra parts from them (ex. the comma from ș) with an empty string using `replace(/[\u0300-\u036f]/g, "")` (regular expression) and converts the string `toLowerCase()`.
`isMyCourse(staffName: string, fullName: string)` is one of the most important frontend functions of the app because the app is projected to handle only each staff's personal activities extracted from the timetable. Discrepancies between the name that exists in the timetable and the name associated with the Nextcloud account may appear. So, the app starts by formatting the `staffName` to lowercase and eliminating whitespaces: `cleanStaff`. Then it proceeds with eliminating the academic titles from the `cleanStaff` with string parsing and functions. A staff member may have multiple titles and that is also handled here. Then both `cleanStaff` and `fullName` are normalized into `normStaff` and `normUser`, respectively. Then these names are formatted and split by spaces in separate words (`staffParts` and `userParts`). After that, the last name is extracted from `staffParts` and the initial of the first name is also extracted from `staffParts` and checks if the last name matches with any element of `userParts` and also if the initial of the first name matches with any element of `userParts`. If both match, it returns true, otherwise false. There is also a fallback mechanism here for checking if the user name is part of the staff name (in case the staff name is just a single word like "Luca").

### [src/main.ts](../src/main.ts)
This is the entry point of the frontend Vue.js application. It is used to initialize the Vue app and mount it to the DOM. It is th first executed code by the frontend when the page is loaded. It uses the `createApp` Vue function to initialize a new instance of the Vue application, and the `mount` function to attach the app to a DOM element with the id `'#dctistafftimekeepingapp'` (this id is defined in `templates/index.php`).









