<?php
/**
 * Sanitises and validates every job field before it is saved as post meta (SPEC §9, §13).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers;

use WP_Error;

/**
 * Pure functions only: no hooks. Each rule returns the clean value, or a WP_Error with a plain-English message.
 */
final class Fields {

	const ORGANISATION    = 'perfcareers_organisation';
	const LOCATION        = 'perfcareers_location';
	const REGION          = 'perfcareers_region';
	const COUNTRY         = 'perfcareers_country';
	const REMOTE          = 'perfcareers_remote';
	const EMPLOYMENT_TYPE = 'perfcareers_employment_type';
	const END_DATE        = 'perfcareers_end_date';
	const APPLY           = 'perfcareers_apply';
	const SALARY_MIN      = 'perfcareers_salary_min';
	const SALARY_MAX      = 'perfcareers_salary_max';
	const SALARY_CURRENCY = 'perfcareers_salary_currency';
	const SALARY_UNIT     = 'perfcareers_salary_unit';

	const EMPLOYMENT_TYPES = array( 'FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'PER_DIEM', 'OTHER' );
	const SALARY_UNITS     = array( 'HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR' );

	/**
	 * Every job meta key. PostType, JobData\Builder and uninstall read this one list.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array(
			self::ORGANISATION,
			self::LOCATION,
			self::REGION,
			self::COUNTRY,
			self::REMOTE,
			self::EMPLOYMENT_TYPE,
			self::END_DATE,
			self::APPLY,
			self::SALARY_MIN,
			self::SALARY_MAX,
			self::SALARY_CURRENCY,
			self::SALARY_UNIT,
		);
	}

	/**
	 * Cleans one field by its meta key.
	 *
	 * @param string $key Meta key from keys().
	 * @param mixed  $raw Value as submitted.
	 * @return mixed Clean value, or WP_Error.
	 */
	public static function sanitise( string $key, $raw ) {
		switch ( $key ) {
			case self::ORGANISATION:
			case self::LOCATION:
			case self::REGION:
				return sanitize_text_field( self::text_of( $raw ) );
			case self::REMOTE:
				return self::flag( $raw );
			case self::COUNTRY:
				return self::country( $raw );
			case self::EMPLOYMENT_TYPE:
				return self::employment_type( $raw );
			case self::END_DATE:
				return self::end_date( $raw );
			case self::APPLY:
				return self::apply_link( $raw );
			case self::SALARY_MIN:
			case self::SALARY_MAX:
				return self::salary_amount( $raw );
			case self::SALARY_CURRENCY:
				return self::currency( $raw );
			case self::SALARY_UNIT:
				return self::salary_unit( $raw );
		}
		return new WP_Error( 'perfcareers_unknown_field', __( 'That job field is not known.', 'performant-careers' ) );
	}

	/**
	 * The apply link: http(s) or mailto only. Anything else is rejected, never repaired.
	 *
	 * The scheme is checked before esc_url_raw(), which would otherwise turn a bare domain into http://.
	 *
	 * @param mixed $raw Submitted link.
	 * @return string|WP_Error
	 */
	public static function apply_link( $raw ) {
		$link  = self::text_of( $raw );
		$error = new WP_Error( 'perfcareers_invalid_apply_link', __( 'The apply link must start with https://, http:// or mailto:.', 'performant-careers' ) );

		if ( ! preg_match( '#^(https?://|mailto:)#i', $link ) ) {
			return $error;
		}
		if ( 0 === strncasecmp( $link, 'mailto:', 7 ) && ! is_email( substr( $link, 7 ) ) ) {
			return $error;
		}

		$clean  = esc_url_raw( $link, array( 'http', 'https', 'mailto' ) );
		$is_web = 0 !== strncasecmp( $clean, 'mailto:', 7 );
		if ( '' === $clean || ( $is_web && ! wp_parse_url( $clean, PHP_URL_HOST ) ) ) {
			return $error;
		}
		return $clean;
	}

	/**
	 * End date in Y-m-d (site time zone). Empty means no end date.
	 *
	 * @param mixed $raw Submitted date.
	 * @return string|WP_Error
	 */
	public static function end_date( $raw ) {
		$date = self::text_of( $raw );
		if ( '' === $date ) {
			return '';
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts ) && checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
			return $date;
		}
		return new WP_Error( 'perfcareers_invalid_date', __( 'The end date must be a real date in the form YYYY-MM-DD.', 'performant-careers' ) );
	}

	/**
	 * Two-letter country code, upper case. Empty is allowed; the required-fields check is JobData's.
	 *
	 * @param mixed $raw Submitted code.
	 * @return string|WP_Error
	 */
	public static function country( $raw ) {
		return self::code( $raw, '/^[A-Z]{2}$/', 'perfcareers_invalid_country', __( 'The country must be a two-letter code, such as GB.', 'performant-careers' ) );
	}

	/**
	 * Currency code (ISO 4217), upper case. Empty is allowed.
	 *
	 * @param mixed $raw Submitted code.
	 * @return string|WP_Error
	 */
	public static function currency( $raw ) {
		return self::code( $raw, '/^[A-Z]{3}$/', 'perfcareers_invalid_currency', __( 'The currency must be a three-letter code, such as GBP.', 'performant-careers' ) );
	}

	/**
	 * One of the JobPosting employment types. Empty is allowed.
	 *
	 * @param mixed $raw Submitted value.
	 * @return string|WP_Error
	 */
	public static function employment_type( $raw ) {
		$type = strtoupper( self::text_of( $raw ) );
		if ( '' === $type || in_array( $type, self::EMPLOYMENT_TYPES, true ) ) {
			return $type;
		}
		return new WP_Error( 'perfcareers_invalid_employment_type', __( 'Choose an employment type from the list.', 'performant-careers' ) );
	}

	/**
	 * Salary unit (per hour, day, week, month or year). Empty is allowed.
	 *
	 * @param mixed $raw Submitted value.
	 * @return string|WP_Error
	 */
	public static function salary_unit( $raw ) {
		$unit = strtoupper( self::text_of( $raw ) );
		if ( '' === $unit || in_array( $unit, self::SALARY_UNITS, true ) ) {
			return $unit;
		}
		return new WP_Error( 'perfcareers_invalid_salary', __( 'Choose a salary period from the list.', 'performant-careers' ) );
	}

	/**
	 * A non-negative plain number such as 45000 or 45.5. Empty is allowed.
	 *
	 * @param mixed $raw Submitted amount.
	 * @return string|WP_Error The number as a string, so the stored value keeps what was typed.
	 */
	public static function salary_amount( $raw ) {
		$amount = self::text_of( $raw );
		if ( '' === $amount || preg_match( '/^\d+(\.\d+)?$/', $amount ) ) {
			return $amount;
		}
		return new WP_Error( 'perfcareers_invalid_salary', __( 'Enter the salary as a plain number, such as 45000.', 'performant-careers' ) );
	}

	/**
	 * Checks that the maximum salary is not below the minimum. Either may be empty.
	 *
	 * @param string $min Clean minimum from salary_amount().
	 * @param string $max Clean maximum from salary_amount().
	 * @return true|WP_Error
	 */
	public static function salary_range( string $min, string $max ) {
		if ( '' === $min || '' === $max || (float) $max >= (float) $min ) {
			return true;
		}
		return new WP_Error( 'perfcareers_invalid_salary', __( 'The maximum salary cannot be less than the minimum.', 'performant-careers' ) );
	}

	/**
	 * Shared check for upper-case codes: trims, upper-cases, then matches the pattern.
	 *
	 * @param mixed  $raw     Submitted code.
	 * @param string $pattern Regex the upper-cased code must match.
	 * @param string $code    Error code.
	 * @param string $message Plain-English message.
	 * @return string|WP_Error
	 */
	private static function code( $raw, string $pattern, string $code, string $message ) {
		$value = strtoupper( self::text_of( $raw ) );
		if ( '' === $value || preg_match( $pattern, $value ) ) {
			return $value;
		}
		return new WP_Error( $code, $message );
	}

	/**
	 * The remote flag: '1' when set, '' (no meta) otherwise.
	 *
	 * @param mixed $raw Submitted value.
	 * @return string
	 */
	private static function flag( $raw ): string {
		return in_array( $raw, array( '1', 1, true, 'on' ), true ) ? '1' : '';
	}

	/**
	 * Trimmed string form of a submitted value; anything that is not a scalar becomes ''.
	 *
	 * @param mixed $raw Submitted value.
	 * @return string
	 */
	private static function text_of( $raw ): string {
		return is_scalar( $raw ) ? trim( (string) $raw ) : '';
	}
}
