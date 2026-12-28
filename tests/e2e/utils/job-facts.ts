/**
 * Helpers for job-facts.spec.ts: the stored job as REST returns it with context=edit, and the few rules a
 * visitor-facing text follows, written out again here so the spec compares the page with the data, not with itself.
 */

export type StoredJob = {
	id: number;
	status: string;
	date: string; // post_date, site time, no offset.
	date_gmt: string;
	password: string;
	title: { raw: string };
	link: string;
	meta: Record< string, string >;
};

/** The site's offset from UTC in minutes, read from one stored post (post_date minus post_date_gmt). */
export function siteOffsetMinutes( job: StoredJob ): number {
	return ( Date.parse( `${ job.date }Z` ) - Date.parse( `${ job.date_gmt }Z` ) ) / 60_000;
}

/** Y-m-d in the site's time zone, days from now. */
export function siteDay( offsetMinutes: number, days = 0 ): string {
	const now = new Date( Date.now() + offsetMinutes * 60_000 );
	now.setUTCDate( now.getUTCDate() + days );
	return now.toISOString().slice( 0, 10 );
}

/** The Expiry rule: open while published, without a password, and the end date (the last open day) has not passed. */
export function isListed( job: StoredJob, today: string ): boolean {
	const end = job.meta.perfcareers_end_date ?? '';
	return job.status === 'publish' && job.password === '' && ( end === '' || end >= today );
}

/** Templates::place(): "Remote", or location, region and country joined with ", ". */
export function placeText( meta: Record< string, string > ): string {
	if ( meta.perfcareers_remote === '1' ) {
		return 'Remote';
	}
	return [ meta.perfcareers_location, meta.perfcareers_region, meta.perfcareers_country ].filter( ( part ) => part ).join( ', ' );
}

const MONTHS = [ 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December' ];
const DAYS = [ 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ];

/** A Y-m-d day in a PHP date format (the site's date_format), for the date characters WordPress offers. English only. */
export function phpDate( ymd: string, format: string ): string {
	const [ year, month, day ] = ymd.split( '-' ).map( Number );
	const weekday = new Date( Date.UTC( year, month - 1, day ) ).getUTCDay();
	const pad = ( value: number ) => String( value ).padStart( 2, '0' );
	const suffix = day % 10 === 1 && day !== 11 ? 'st' : day % 10 === 2 && day !== 12 ? 'nd' : day % 10 === 3 && day !== 13 ? 'rd' : 'th';
	const parts: Record< string, string > = {
		d: pad( day ),
		j: String( day ),
		S: suffix,
		D: DAYS[ weekday ].slice( 0, 3 ),
		l: DAYS[ weekday ],
		m: pad( month ),
		n: String( month ),
		F: MONTHS[ month - 1 ],
		M: MONTHS[ month - 1 ].slice( 0, 3 ),
		Y: String( year ),
		y: String( year ).slice( 2 ),
	};
	let out = '';
	for ( let i = 0; i < format.length; i++ ) {
		const char = format[ i ];
		if ( char === '\\' ) {
			out += format[ ++i ] ?? '';
		} else if ( char in parts ) {
			out += parts[ char ];
		} else if ( /[a-zA-Z]/.test( char ) ) {
			throw new Error( `phpDate: the format character "${ char }" in "${ format }" is not handled` );
		} else {
			out += char;
		}
	}
	return out;
}
