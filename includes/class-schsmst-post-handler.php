<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SCHSMST_Post_Handler {

	private static $instance = null;
	private $processing = false;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'save_post', array( $this, 'on_save_post' ), 10, 3 );
	}

	public function on_save_post( $post_id, $post, $update ) {
		if ( $this->processing ) return;

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) return;
		if ( wp_is_post_revision( $post_id ) ) return;
		if ( 'auto-draft' === $post->post_status ) return;

		if ( 'post' !== $post->post_type ) {
			return;
		}

		$post_type_object = get_post_type_object( $post->post_type );
		if ( ! current_user_can( $post_type_object->cap->edit_post, $post_id ) ) {
			return;
		}

		$this->processing = true;
		$this->process_post( $post_id, $post );
		$this->processing = false;
	}

	public function process_post( $post_id, $post ) {
		$content = apply_filters( 'the_content', $post->post_content );
		$qa_pairs = SCHSMST_FAQ_Detector::detect_qa_pairs( $content, $post_id );

		if ( $qa_pairs ) {
			$schema = SCHSMST_FAQ_Schema::generate_schema( $qa_pairs, $post_id );

			if ( $schema ) {
				update_post_meta( $post_id, '_schsmst_faq_schema', $schema );
				update_post_meta( $post_id, '_schsmst_last_check', current_time( 'timestamp' ) );
				update_post_meta( $post_id, '_schsmst_qa_count', count( $qa_pairs ) );
			} else {
				delete_post_meta( $post_id, '_schsmst_faq_schema' );
				delete_post_meta( $post_id, '_schsmst_qa_count' );
			}
		} else {
			delete_post_meta( $post_id, '_schsmst_faq_schema' );
			delete_post_meta( $post_id, '_schsmst_qa_count' );
			update_post_meta( $post_id, '_schsmst_last_check', current_time( 'timestamp' ) );
		}
	}

	public static function process_single_post( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
			return false;
		}

		if ( 'publish' !== $post->post_status ) {
			return false;
		}

		$instance = self::get_instance();
		$instance->processing = true;
		$instance->process_post( $post_id, $post );
		$instance->processing = false;

		return true;
	}
}
