**[Date: 26-03-2026]**
- Started working on timetable data extraction logic
- The UPT timetable is stored in a `.xlsx` file at a OneDrive link like:
*https://uptro29158-my.sharepoint.com/:x:/g/personal/ana_dan_upt_ro/IQDDx-awZXBRRLYZuHigTmGPAcwxeBOV6yr2kTruw5XhFwA?rtime=hA0tE0GL3kg*
- My goal is to download the Excel file directly since HTML scraping is not practical here
- The file can be downloaded by changing the last parameter to `?download=1`
- On first try, I tried doing a simple GET request using the Nextcloud HTTP Client service `IClientService`, but that didn't as I kept getting 403 Forbidden access
- I had to send throgh the GET request header a User-Agent because Microsoft uses a bot-protection mechanism, so a simple request doesn't work
- In my case, I used `Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36` to simulate the request as a real one from a modern browser (Chrome/Edge on Windows 10) and it worked
- I managed to download the timetable Excel file and stored it in the Nextcloud `tmp` files and created a dummy plain text response to verify this
`{"status":"OK","path":"\/tmp\/oc_tmp_PDbybKEdzBeq9kT8AKmgDbqsbcymzAa8.xlsx","size_bytes":45562}`