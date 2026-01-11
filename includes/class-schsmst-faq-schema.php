<?php
/**
 * Schema Generator Class
 *
 * Generates JSON-LD FAQ schema from Q&A pairs.
 *
 * @package Smart_Structured_Data
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SCHSMST_FAQ_Schema
 */
class SCHSMST_FAQ_Schema {

	/**
	 * Generate FAQ schema from Q&A pairs
	 *
	 * @param array $qa_pairs Array of Q&A pairs.
	 * @param int   $post_id Post ID.
	 * @return string|false JSON-LD schema or false on failure.
	 */
	public static function generate_schema( $qa_pairs, $post_id ) {
		if ( empty( $qa_pairs ) || ! is_array( $qa_pairs ) ) {
			return false;
		}

		// Build main entities array
		$main_entities = array();

		foreach ( $qa_pairs as $pair ) {
			if ( empty( $pair['question'] ) || empty( $pair['answer'] ) ) {
				continue;
			}

			$main_entities[] = array(
				'@type'          => 'Question',
				'name'           => $pair['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $pair['answer'],
				),
			);
		}

		// Don't create schema if no valid pairs
		if ( empty( $main_entities ) ) {
			return false;
		}

		// Build the complete schema
		$schema = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $main_entities,
		);

		// Encode to JSON
		$json = wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT );

		return $json ? $json : false;
	}

	/**
	 * Validate schema JSON
	 *
	 * @param string $schema JSON schema.
	 * @return bool
	 */
	public static function validate_schema( $schema ) {
		if ( empty( $schema ) ) {
			return false;
		}

		// Decode JSON
		$decoded = json_decode( $schema, true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return false;
		}

		// Check required properties
		if ( ! isset( $decoded['@context'] ) || ! isset( $decoded['@type'] ) || ! isset( $decoded['mainEntity'] ) ) {
			return false;
		}

		// Check type
		if ( 'FAQPage' !== $decoded['@type'] ) {
			return false;
		}

		// Check main entity is array and not empty
		if ( ! is_array( $decoded['mainEntity'] ) || empty( $decoded['mainEntity'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get schema output for frontend
	 *
	 * @param string $schema JSON schema.
	 * @return string
	 */
	public static function get_schema_output( $schema ) {
		if ( ! self::validate_schema( $schema ) ) {
			return '';
		}

		return '<script type="application/ld+json">' . wp_kses( $schema, array() ) . '</script>';
	}
}
