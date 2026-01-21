<?php
/**
 * Batch Processor Class
 *
 * Handles batch processing of existing posts.
 *
 * @package Smart_Structured_Data
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SCHSMST_Batch_Processor
 */
class SCHSMST_Batch_Processor {

	/**
	 * Instance
	 *
	 * @var SCHSMST_Batch_Processor
	 */
	private static $instance = null;

	/**
	 * Batch size
	 *
	 * @var int
	 */
	const BATCH_SIZE = 20;

	/**
	 * Get instance
	 *
	 * @return SCHSMST_Batch_Processor
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		add_action( 'wp_ajax_schsmst_start_batch_scan', array( $this, 'start_batch_scan' ) );
		add_action( 'wp_ajax_schsmst_process_batch', array( $this, 'process_batch' ) );
		add_action( 'wp_ajax_schsmst_get_batch_status', array( $this, 'get_batch_status' ) );
	}

	/**
	 * Start batch scan
	 */
	public function start_batch_scan() {
		check_ajax_referer( 'schsmst_batch_scan', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'schemasense-smart-structured-data' ) ) );
		}

		$post_type = isset( $_POST['post_type'] ) ? sanitize_key( $_POST['post_type'] ) : 'post';
		
		if ( ! in_array( $post_type, array( 'post', 'page' ), true ) ) {
			$post_type = 'post';
		}

		$total = $this->count_total_posts( $post_type );

		if ( 0 === $total ) {
			wp_send_json_error( array( 'message' => __( 'No items found to process.', 'schemasense-smart-structured-data' ) ) );
		}

		update_option( 'schsmst_batch_processing', true );
		update_option( 'schsmst_batch_offset', 0 );
		update_option( 'schsmst_batch_total', $total );
		update_option( 'schsmst_batch_post_type', $post_type );

		wp_send_json_success(
			array(
				'total'   => $total,
				'offset'  => 0,
				'message' => __( 'Batch scan started.', 'schemasense-smart-structured-data' ),
			)
		);
	}

	/**
	 * Process batch
	 */
	public function process_batch() {
		// Verify nonce
		check_ajax_referer( 'schsmst_batch_scan', 'nonce' );

		// Check permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'schemasense-smart-structured-data' ) ) );
		}

		// Check if batch is in progress
		if ( ! get_option( 'schsmst_batch_processing' ) ) {
			wp_send_json_error( array( 'message' => __( 'No batch process in progress.', 'schemasense-smart-structured-data' ) ) );
		}

		$offset = (int) get_option( 'schsmst_batch_offset', 0 );
		$total  = (int) get_option( 'schsmst_batch_total', 0 );
		$post_type = get_option( 'schsmst_batch_post_type', 'post' );

		$posts = $this->get_posts_batch( $offset, self::BATCH_SIZE, $post_type );

		if ( empty( $posts ) ) {
			// Batch complete
			$this->complete_batch();
			
			wp_send_json_success(
				array(
					'complete' => true,
					'offset'   => $total,
					'total'    => $total,
					'message'  => __( 'Batch scan completed.', 'schemasense-smart-structured-data' ),
				)
			);
		}

		// Process posts
		$processed = 0;
		foreach ( $posts as $post_id ) {
			SCHSMST_Post_Handler::process_single_post( $post_id );
			$processed++;
		}

		// Update offset
		$new_offset = $offset + $processed;
		update_option( 'schsmst_batch_offset', $new_offset );

		// Check if complete
		if ( $new_offset >= $total ) {
			$this->complete_batch();
			
			wp_send_json_success(
				array(
					'complete' => true,
					'offset'   => $total,
					'total'    => $total,
					'message'  => __( 'Batch scan completed.', 'schemasense-smart-structured-data' ),
				)
			);
		}

		wp_send_json_success(
			array(
				'complete' => false,
				'offset'   => $new_offset,
				'total'    => $total,
				'message'  => sprintf(
					/* translators: 1: processed count, 2: total count */
					__( 'Processing: %1$d/%2$d posts', 'schemasense-smart-structured-data' ),
					$new_offset,
					$total
				),
			)
		);
	}

	/**
	 * Get batch status
	 */
	public function get_batch_status() {
		// Verify nonce
		check_ajax_referer( 'schsmst_batch_scan', 'nonce' );

		// Check permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'schemasense-smart-structured-data' ) ) );
		}

		$is_processing = get_option( 'schsmst_batch_processing', false );
		$offset        = (int) get_option( 'schsmst_batch_offset', 0 );
		$total         = (int) get_option( 'schsmst_batch_total', 0 );

		wp_send_json_success(
			array(
				'processing' => $is_processing,
				'offset'     => $offset,
				'total'      => $total,
			)
		);
	}

	/**
	 * Complete batch processing
	 */
	private function complete_batch() {
		delete_option( 'schsmst_batch_processing' );
		delete_option( 'schsmst_batch_offset' );
		delete_option( 'schsmst_batch_total' );
	}

	/**
	 * Count total posts to process
	 *
	 * @return int
	 */
	private function count_total_posts( $post_type = 'post' ) {
		global $wpdb;

		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} 
				WHERE post_type = %s 
				AND post_status = 'publish'",
				$post_type
			)
		);

		return (int) $count;
	}

	private function get_posts_batch( $offset, $limit, $post_type = 'post' ) {
		global $wpdb;

		$post_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} 
				WHERE post_type = %s 
				AND post_status = 'publish' 
				ORDER BY ID ASC 
				LIMIT %d OFFSET %d",
				$post_type,
				$limit,
				$offset
			)
		);

		return array_map( 'intval', $post_ids );
	}
}
