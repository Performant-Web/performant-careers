<?php
/**
 * A complete job, for the required-fields test (SPEC §12).
 *
 * @package Performant\Careers
 */

return array(
	'post' => array(
		'post_type'    => 'perfcareers_job',
		'post_status'  => 'publish',
		'post_title'   => 'Warehouse Lead',
		'post_content' => 'Run the <strong>night</strong> shift.',
		'post_date'    => '2026-03-01 09:00:00',
	),
	'meta' => array(
		'perfcareers_organisation' => 'Acme Ltd',
		'perfcareers_location'     => 'Leeds',
		'perfcareers_country'      => 'GB',
	),
);
