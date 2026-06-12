function getOrthodoxEasterDate(year) {
    const a = year % 19;
    const b = year % 4;
    const c = year % 7;
    const d = (19 * a + 15) % 30;
    const e = (2 * b + 4 * c + 6 * d + 6) % 7;
    const f = d + e;
    
    const month = (f <= 9) ? 2 : 3; // 0-indexed: 2=March, 3=April
    const day = (f <= 9) ? (22 + f) : (f - 9);
    
    const julianDate = new Date(year, month, day);
    // Add 13 days for Julian to Gregorian drift
    julianDate.setDate(julianDate.getDate() + 13);
    return julianDate;
}

function getCatholicEasterDate(year) {
    const a = year % 19;
    const b = Math.floor(year / 100);
    const c = year % 100;
    const d = Math.floor(b / 4);
    const e = b % 4;
    const f = Math.floor((b + 8) / 25);
    const g = Math.floor((b - f + 1) / 3);
    const h = (19 * a + b - d - g + 15) % 30;
    const i = Math.floor(c / 4);
    const k = c % 4;
    const L = (32 + 2 * e + 2 * i - h - k) % 7;
    const m = Math.floor((a + 11 * h + 22 * L) / 451);
    
    const month = Math.floor((h + L - 7 * m + 114) / 31) - 1; // 0-indexed
    const day = ((h + L - 7 * m + 114) % 31) + 1;
    
    return new Date(year, month, day);
}

console.log("Orthodox 2026:", getOrthodoxEasterDate(2026).toISOString());
console.log("Catholic 2026:", getCatholicEasterDate(2026).toISOString());
