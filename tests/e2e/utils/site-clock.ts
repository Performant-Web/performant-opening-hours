// Site-local moments for specs with a fake clock. The zone has no daylight saving time,
// so local times are a fixed offset from UTC.
export const ZONE = 'America/Regina';
const OFFSET_HOURS = -6;
const DAY = 86_400_000;

/** Midnight UTC of today's date in the site's zone, as the date's Date.UTC value. */
export function siteToday(): number {
	const local = new Date( Date.now() + OFFSET_HOURS * 3_600_000 );
	return Date.UTC( local.getUTCFullYear(), local.getUTCMonth(), local.getUTCDate() );
}

/** The next date (1 to 7 days from today, site's zone) on this weekday; 0 is Sunday. */
export function next( weekday: number ): number {
	const today = siteToday();
	const ahead = ( ( weekday - new Date( today ).getUTCDay() + 7 ) % 7 ) || 7;
	return today + ahead * DAY;
}

/** The instant of a site-local time on a date from next() or siteToday(). */
export function at( date: number, hhmm: string, plusDays = 0 ): Date {
	const [ h, m ] = hhmm.split( ':' ).map( Number );
	return new Date( date + plusDays * DAY + ( h - OFFSET_HOURS ) * 3_600_000 + m * 60_000 );
}
