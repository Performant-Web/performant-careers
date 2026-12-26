<?php
/**
 * Turns a job into the JobPosting array, or nothing when a required field is missing (SPEC §8 F4, §9).
 *
 * @package Performant\Careers
 */

namespace Performant\Careers\JobData;

use Performant\Careers\Expiry;
use Performant\Careers\Fields;
use WP_Post;

/**
 * Builds data only; JobData\Printer prints it and asks Expiry whether the job is open.
 */
final class Builder {

	/**
	 * The JobPosting array for a job.
	 *
	 * @param WP_Post $post The job.
	 * @return array<string,mixed>|null Null when missing() is not empty.
	 */
	public static function build( WP_Post $post ): ?array {
		if ( array() !== self::missing( $post ) ) {
			return null;
		}

		$data = array(
			'@context'           => 'https://schema.org',
			'@type'              => 'JobPosting',
			'title'              => self::title( $post ),
			'description'        => self::description( $post ),
			'datePosted'         => mysql2date( 'c', $post->post_date, false ),
			'hiringOrganization' => array(
				'@type'  => 'Organization',
				'name'   => self::meta( $post, Fields::ORGANISATION ),
				'sameAs' => home_url(),
			),
		);
		$data = array_merge( $data, self::location( $post ) );

		$type = self::meta( $post, Fields::EMPLOYMENT_TYPE );
		if ( '' !== $type ) {
			$data['employmentType'] = $type;
		}
		$closes = Expiry::closes_at( $post );
		if ( null !== $closes ) {
			$data['validThrough'] = wp_date( 'c', $closes );
		}
		$salary = self::salary( $post );
		if ( null !== $salary ) {
			$data['baseSalary'] = $salary;
		}
		$data['url'] = get_permalink( $post );
		return $data;
	}

	/**
	 * Keys of the required fields that are empty: title, description, organisation, location, and country for a remote job.
	 *
	 * @param WP_Post $post The job.
	 * @return string[]
	 */
	public static function missing( WP_Post $post ): array {
		$missing = array();
		if ( '' === self::title( $post ) ) {
			$missing[] = 'title';
		}
		if ( '' === self::description( $post ) ) {
			$missing[] = 'description';
		}
		if ( '' === self::meta( $post, Fields::ORGANISATION ) ) {
			$missing[] = 'organisation';
		}
		if ( '' === self::meta( $post, Fields::REMOTE ) && '' === self::meta( $post, Fields::LOCATION ) ) {
			$missing[] = 'location';
		}
		// Google asks for a country only where it names who may apply: a remote job.
		if ( '' !== self::meta( $post, Fields::REMOTE ) && '' === self::meta( $post, Fields::COUNTRY ) ) {
			$missing[] = 'country';
		}
		return $missing;
	}

	/**
	 * On-site address, or the remote marker with the country people may apply from.
	 *
	 * @param WP_Post $post The job.
	 * @return array<string,mixed>
	 */
	private static function location( WP_Post $post ): array {
		$country = self::meta( $post, Fields::COUNTRY );
		if ( '' !== self::meta( $post, Fields::REMOTE ) ) {
			return array(
				'jobLocationType'               => 'TELECOMMUTE',
				'applicantLocationRequirements' => array(
					'@type' => 'Country',
					'name'  => $country,
				),
			);
		}
		$address = array(
			'@type'           => 'PostalAddress',
			'addressLocality' => self::meta( $post, Fields::LOCATION ),
		);
		$region  = self::meta( $post, Fields::REGION );
		if ( '' !== $region ) {
			$address['addressRegion'] = $region;
		}
		if ( '' !== $country ) {
			$address['addressCountry'] = $country;
		}
		return array(
			'jobLocation' => array(
				'@type'   => 'Place',
				'address' => $address,
			),
		);
	}

	/**
	 * A salary only when an amount, a currency and a unit are all set.
	 *
	 * @param WP_Post $post The job.
	 * @return array<string,mixed>|null
	 */
	private static function salary( WP_Post $post ): ?array {
		$min      = self::meta( $post, Fields::SALARY_MIN );
		$max      = self::meta( $post, Fields::SALARY_MAX );
		$currency = self::meta( $post, Fields::SALARY_CURRENCY );
		$unit     = self::meta( $post, Fields::SALARY_UNIT );
		if ( ( '' === $min && '' === $max ) || '' === $currency || '' === $unit ) {
			return null;
		}
		$value = array( '@type' => 'QuantitativeValue' );
		if ( '' !== $min && '' !== $max ) {
			$value['minValue'] = (float) $min;
			$value['maxValue'] = (float) $max;
		} else {
			$value['value'] = (float) ( '' !== $min ? $min : $max );
		}
		$value['unitText'] = $unit;
		return array(
			'@type'    => 'MonetaryAmount',
			'currency' => $currency,
			'value'    => $value,
		);
	}

	/**
	 * Plain-text title.
	 *
	 * @param WP_Post $post The job.
	 */
	private static function title( WP_Post $post ): string {
		return trim( wp_strip_all_tags( $post->post_title ) );
	}

	/**
	 * Description: wpautop of the content (not the_content, so no other plugin adds to it), cut to the tags Google allows.
	 *
	 * @param WP_Post $post The job.
	 */
	private static function description( WP_Post $post ): string {
		$allowed = array_fill_keys( array( 'p', 'br', 'ul', 'ol', 'li', 'strong', 'em', 'h2', 'h3', 'h4' ), array() );
		return trim( wp_kses( wpautop( $post->post_content ), $allowed ) );
	}

	/**
	 * One job field as a string.
	 *
	 * @param WP_Post $post The job.
	 * @param string  $key  Meta key.
	 */
	private static function meta( WP_Post $post, string $key ): string {
		$value = get_post_meta( $post->ID, $key, true );
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}
