<?php
/**
 * Frontend Class
 *
 * Handles frontend output of schema and collapsible Q&A.
 *
 * @package Smart_Structured_Data
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SCHSMST_Frontend
 */
class SCHSMST_Frontend {

	/**
	 * Instance
	 *
	 * @var SCHSMST_Frontend
	 */
	private static $instance = null;

	/**
	 * Get instance
	 *
	 * @return SCHSMST_Frontend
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
		add_action( 'wp_head', array( $this, 'output_schema' ), 1 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );
		add_filter( 'the_content', array( $this, 'enhance_qa_content' ), 999 );
	}

	/**
	 * Output schema in head
	 */
	public function output_schema() {
		// Only on singular posts/pages
		if ( ! is_singular( array( 'post', 'page' ) ) ) {
			return;
		}

		// Don't output on paginated posts beyond page 1
		if ( is_paged() ) {
			return;
		}

		$post_id = get_the_ID();
		$schema  = get_post_meta( $post_id, '_schsmst_faq_schema', true );

		if ( empty( $schema ) ) {
			return;
		}

		// Validate schema before output
		if ( ! SCHSMST_FAQ_Schema::validate_schema( $schema ) ) {
			return;
		}

		// Output schema
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Schema output is already escaped in get_schema_output()
		echo SCHSMST_FAQ_Schema::get_schema_output( $schema ) . "\n";
	}

	/**
	 * Enqueue frontend assets
	 */
	public function enqueue_frontend_assets() {
		// Only on singular posts/pages
		if ( ! is_singular( array( 'post', 'page' ) ) ) {
			return;
		}

		// Check if collapsible is enabled
		if ( '1' !== get_option( 'schsmst_enable_collapsible', '0' ) ) {
			return;
		}

		// Check if post has FAQ schema
		$post_id = get_the_ID();
		$schema  = get_post_meta( $post_id, '_schsmst_faq_schema', true );

		if ( empty( $schema ) ) {
			return;
		}

		// Enqueue CSS
		wp_enqueue_style(
			'schsmst-frontend',
			SCHSMST_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			SCHSMST_VERSION
		);

		// Enqueue JS
		wp_enqueue_script(
			'schsmst-frontend',
			SCHSMST_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			SCHSMST_VERSION,
			true
		);
	}

	/**
	 * Enhance Q&A content with collapsible functionality
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public function enhance_qa_content( $content ) {
		// Check if collapsible is enabled
		if ( '1' !== get_option( 'schsmst_enable_collapsible', '0' ) ) {
			return $content;
		}

		// Only on singular posts/pages
		if ( ! is_singular( array( 'post', 'page' ) ) ) {
			return $content;
		}

		// CRITICAL: Only apply collapsible UI if this post has generated FAQ schema
		// This ensures the UI is only applied when schema is actually output
		// and is synced with the JSON-LD being applied
		$post_id = get_the_ID();
		$schema  = get_post_meta( $post_id, '_schsmst_faq_schema', true );

		if ( empty( $schema ) ) {
			return $content;
		}

		// Validate that schema exists and is valid
		if ( ! SCHSMST_FAQ_Schema::validate_schema( $schema ) ) {
			return $content;
		}

		// Detect Q&A pairs in the content
		$qa_pairs = SCHSMST_FAQ_Detector::detect_qa_pairs( $content, $post_id );

		if ( empty( $qa_pairs ) ) {
			return $content;
		}

		// Enhance content with collapsible wrapper
		$content = $this->wrap_qa_pairs( $content, $qa_pairs );

		return $content;
	}

	/**
	 * Wrap Q&A pairs with collapsible markup
	 *
	 * @param string $content Post content.
	 * @param array  $qa_pairs Q&A pairs.
	 * @return string
	 */
	private function wrap_qa_pairs( $content, $qa_pairs ) {
		// Parse blocks if using Gutenberg
		if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
			return $this->wrap_blocks( $content, $qa_pairs );
		}

		// Fallback to HTML wrapping
		return $this->wrap_html( $content, $qa_pairs );
	}

	/**
	 * Wrap blocks with collapsible markup
	 *
	 * @param string $content Post content.
	 * @param array  $qa_pairs Q&A pairs.
	 * @return string
	 */
	private function wrap_blocks( $content, $qa_pairs ) {
		$blocks = parse_blocks( $content );
		$blocks = $this->process_blocks_for_qa( $blocks, $qa_pairs );
		
		return serialize_blocks( $blocks );
	}

	/**
	 * Process blocks to add Q&A wrappers
	 *
	 * @param array $blocks Blocks.
	 * @param array $qa_pairs Q&A pairs.
	 * @return array
	 */
	private function process_blocks_for_qa( $blocks, $qa_pairs ) {
		$processed = array();
		$in_qa     = false;
		$question  = null;

		foreach ( $blocks as $block ) {
			// Process nested blocks
			if ( ! empty( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = $this->process_blocks_for_qa( $block['innerBlocks'], $qa_pairs );
			}

			// Check if it's a heading that matches a question
			if ( isset( $block['blockName'] ) && 'core/heading' === $block['blockName'] ) {
				$heading_text = wp_strip_all_tags( $block['innerHTML'] );
				
				foreach ( $qa_pairs as $pair ) {
					if ( stripos( $heading_text, $pair['question'] ) !== false ) {
						$question = $pair['question'];
						$block['innerHTML'] = '<div class="schsmst-question-wrapper" data-schsmst-question>' . 
							'<div class="schsmst-question-header">' . 
							$block['innerHTML'] . 
						'<span class="schsmst-toggle" aria-label="' . esc_attr__( 'Toggle answer', 'schemasense-smart-structured-data' ) . '"></span>' .
							'</div>';
						$in_qa = true;
						break;
					}
				}
			}

			// Check if it's an answer following a question
			if ( $in_qa && $question && isset( $block['blockName'] ) && 'core/paragraph' === $block['blockName'] ) {
				$block['innerHTML'] = '<div class="schsmst-answer-wrapper">' . $block['innerHTML'] . '</div></div>';
				$in_qa = false;
				$question = null;
			}

			$processed[] = $block;
		}

		return $processed;
	}

	/**
	 * Wrap HTML with collapsible markup
	 *
	 * @param string $content Post content.
	 * @param array  $qa_pairs Q&A pairs.
	 * @return string
	 */
	private function wrap_html( $content, $qa_pairs ) {
		// Load HTML into DOMDocument
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );
		
		// Find all headings and paragraphs (questions can be either)
		$elements = $xpath->query( '//h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //p' );
		
		$processed_nodes = array(); // Track already processed nodes

		foreach ( $elements as $element ) {
			// Skip if already processed
			if ( in_array( spl_object_hash( $element ), $processed_nodes, true ) ) {
				continue;
			}
			
			$element_text = trim( $element->textContent );
			$node_name = strtolower( $element->nodeName );
			
			// Check if this element matches a question
			foreach ( $qa_pairs as $pair ) {
				$question_normalized = trim( $pair['question'] );
				$element_normalized = trim( $element_text );
				
				// Match question text (accounting for minor formatting differences)
				if ( $question_normalized === $element_normalized || 
					 stripos( $element_normalized, $question_normalized ) !== false ) {
					
					// Collect answer paragraphs
					$answer_paragraphs = array();
					$next_element = $element->nextSibling;
					
					while ( $next_element ) {
						if ( $next_element->nodeType === XML_ELEMENT_NODE ) {
							$next_node_name = strtolower( $next_element->nodeName );
							
							if ( 'p' === $next_node_name ) {
								// Check if this paragraph is another question
								$is_question = false;
								$next_text = trim( $next_element->textContent );
								foreach ( $qa_pairs as $check_pair ) {
									if ( trim( $check_pair['question'] ) === $next_text || 
										 stripos( $next_text, trim( $check_pair['question'] ) ) !== false ) {
										$is_question = true;
										break;
									}
								}
								
								if ( $is_question ) {
									break; // Stop collecting, hit next question
								}
								
								// This is an answer paragraph
								$answer_paragraphs[] = $next_element;
								$processed_nodes[] = spl_object_hash( $next_element );
							} elseif ( in_array( $next_node_name, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
								// Hit another heading, stop
								break;
							}
						}
						$next_element = $next_element->nextSibling;
					}
					
					// Only wrap if we found answer paragraphs
					if ( ! empty( $answer_paragraphs ) ) {
						// Create wrapper div
						$wrapper = $dom->createElement( 'div' );
						$wrapper->setAttribute( 'class', 'schsmst-question-wrapper' );
						$wrapper->setAttribute( 'data-schsmst-question', '' );

						// Create header div
						$header = $dom->createElement( 'div' );
						$header->setAttribute( 'class', 'schsmst-question-header' );

						// Create toggle span
						$toggle = $dom->createElement( 'span' );
						$toggle->setAttribute( 'class', 'schsmst-toggle' );
						$toggle->setAttribute( 'aria-label', 'Toggle answer' );
						
						// Create answer wrapper div
						$answer_wrapper = $dom->createElement( 'div' );
						$answer_wrapper->setAttribute( 'class', 'schsmst-answer-wrapper' );

						// Clone question element
						$element_clone = $element->cloneNode( true );

						// Build structure
						$header->appendChild( $element_clone );
						$header->appendChild( $toggle );
						$wrapper->appendChild( $header );
						
						// Add all answer paragraphs to answer wrapper
						foreach ( $answer_paragraphs as $para ) {
							$para_clone = $para->cloneNode( true );
							$answer_wrapper->appendChild( $para_clone );
						}
						
						$wrapper->appendChild( $answer_wrapper );

						// Replace question element with wrapper
						$element->parentNode->replaceChild( $wrapper, $element );

						// Remove original answer paragraphs
						foreach ( $answer_paragraphs as $para ) {
							if ( $para->parentNode ) {
								$para->parentNode->removeChild( $para );
							}
						}
						
						$processed_nodes[] = spl_object_hash( $element );
					}
					
					break; // Found matching question, stop checking other pairs
				}
			}
		}

		return $dom->saveHTML();
	}
}
