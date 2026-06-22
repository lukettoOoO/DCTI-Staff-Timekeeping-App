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

## [src/api/activities.ts](../src/api/activities.ts)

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




