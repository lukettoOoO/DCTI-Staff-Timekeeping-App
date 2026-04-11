**[Date: 26-03-2026]**
- Started working on timetable data extraction logic
- The UPT timetable is stored in a `.xlsx` file at a OneDrive link like:
*https://uptro29158-my.sharepoint.com/:x:/g/personal/ana_dan_upt_ro/IQDDx-awZXBRRLYZuHigTmGPAcwxeBOV6yr2kTruw5XhFwA?rtime=hA0tE0GL3kg*
- My goal is to download the Excel file directly since HTML scraping is not practical here
- The file can be downloaded by changing the last parameter to `?download=1`
- On first try, I tried doing a simple GET request using the Nextcloud HTTP Client service `IClientService`, but that didn't as I kept getting 403 Forbidden access
- I had to send throgh the GET request header a User-Agent because Microsoft uses a bot-protection mechanism, so a simple request doesn't work
- In my case, I used `Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36` to simulate the request as a real one from a modern browser (Chrome/Edge on Windows 10) but that also didn't work since I have to use Microsoft Entra ID for access token and Microsoft Graph API, so I'll test with a local timetable Excel file for now
- I will later create an upload form for the Excel timetable file
- An `.xlsx` file is just a `.zip` archive with directory structures and sheets represented as `.xml` files, so data extraction from an Excel file is just XML file parsing
- The structure of the extracted Excel file is
```bash
.
├── _rels
├── [Content_Types].xml
├── docProps
│   ├── app.xml
│   └── core.xml
└── xl
    ├── _rels
    │   └── workbook.xml.rels
    ├── sharedStrings.xml
    ├── styles.xml
    ├── theme
    │   └── theme1.xml
    ├── workbook.xml
    └── worksheets
        ├── sheet1.xml
        ...
        └── sheet15.xml

```
- `sharedStrings.xml` contains all the text content in the file, so in my case, this is where the most valuable data is such as lecture names, the name of the staff that holds the lecture and the time intervals

**[Date: 27-03-2026]**
- used regular expressions to extract the activity name, type (course/seminar/lab) and returned this info through a plain text response in json format like:
```json
{
    "activity": "Administrarea sistemelor de operare",
    "type": "curs opț.",
    "staff": "M. Marcu",
    "location": "303CP"
},
```
- made an Excel file upload form