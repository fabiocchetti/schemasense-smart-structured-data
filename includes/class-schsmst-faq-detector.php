<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class SCHSMST_FAQ_Detector {

	public static function detect_qa_pairs( $content, $post_id ) {
		if ( self::skip_detection( $content, $post_id ) ) {
			return false;
		}

		$qa_pairs = self::detect_faq_section( $content );
		
		if ( empty( $qa_pairs ) ) {
			$qa_pairs = self::detect_qa_format( $content );
		}

		$qa_pairs = self::deduplicate_questions( $qa_pairs );

		return ! empty( $qa_pairs ) ? $qa_pairs : false;
	}

	private static function skip_detection( $content, $post_id ) {
		if ( has_block( 'yoast/faq-block', $post_id ) ) {
			return true;
		}

		if ( self::has_existing_faq_schema( $content ) ) {
			return true;
		}

		// Only skip if Yoast FAQ block is present (which adds its own schema)
		$skip_patterns = array(
			'wp-block-yoast-faq',
		);

		foreach ( $skip_patterns as $pattern ) {
			if ( stripos( $content, $pattern ) !== false ) {
				return true;
			}
		}

		return false;
	}

	private static function has_existing_faq_schema( $content ) {
		if ( preg_match( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>/i', $content, $matches ) ) {
			preg_match_all( '/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $content, $scripts );
			
			if ( ! empty( $scripts[1] ) ) {
				foreach ( $scripts[1] as $script ) {
					// Only check for FAQ-specific schema, not all schemas
					$decoded = json_decode( $script, true );
					if ( isset( $decoded['@type'] ) && 'FAQPage' === $decoded['@type'] ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	private static function detect_faq_section( $content ) {
		$qa_pairs = array();
		
		if ( function_exists( 'parse_blocks' ) && has_blocks( $content ) ) {
			$blocks = parse_blocks( $content );
			$qa_pairs = self::extract_qa_from_faq_blocks( $blocks );
		}
		
		if ( empty( $qa_pairs ) ) {
			$qa_pairs = self::extract_qa_from_details_elements( $content );
		}
		
		if ( empty( $qa_pairs ) ) {
			$qa_pairs = self::extract_qa_from_faq_html( $content );
		}

		return $qa_pairs;
	}

	private static function extract_qa_from_faq_blocks( $blocks ) {
		$qa_pairs = array();
		$in_faq = false;
		$current = array();

		foreach ( $blocks as $block ) {
			if ( ! empty( $block['innerBlocks'] ) ) {
				$nested_qa = self::extract_qa_from_faq_blocks( $block['innerBlocks'] );
				$qa_pairs = array_merge( $qa_pairs, $nested_qa );
			}

			if ( isset( $block['blockName'] ) && 'core/heading' === $block['blockName'] ) {
				$heading_text = wp_strip_all_tags( $block['innerHTML'] );
				
				if ( self::is_faq_heading( $heading_text ) ) {
					$in_faq = true;
					continue;
				} elseif ( $in_faq && self::looks_like_section_heading( $heading_text ) ) {
					$in_faq = false;
				}
			}

			if ( $in_faq ) {
				if ( isset( $block['blockName'] ) && 'core/heading' === $block['blockName'] ) {
					if ( ! empty( $current['question'] ) && ! empty( $current['answer'] ) ) {
						$qa_pairs[] = $current;
						$current = array();
					}
					
					$heading_text = wp_strip_all_tags( $block['innerHTML'] );
					if ( strlen( trim( $heading_text ) ) >= 5 ) {
						$current['question'] = self::sanitize_text( $heading_text );
						$current['answer'] = '';
					}
				}

				if ( isset( $block['blockName'] ) && 'core/paragraph' === $block['blockName'] ) {
					$paragraph_text = wp_strip_all_tags( $block['innerHTML'] );
					$trimmed_text = trim( $paragraph_text );
					
					if ( self::is_paragraph_question( $trimmed_text ) ) {
						if ( ! empty( $current['question'] ) && ! empty( $current['answer'] ) ) {
							$qa_pairs[] = $current;
							$current = array();
						}
						
						$current['question'] = self::sanitize_text( $trimmed_text );
						$current['answer'] = '';
					} elseif ( ! empty( $current['question'] ) && ! empty( $trimmed_text ) ) {
						if ( ! empty( $current['answer'] ) ) {
							$current['answer'] .= ' ';
						}
						$current['answer'] .= self::sanitize_text( $trimmed_text );
					}
				}
			}
		}

		if ( ! empty( $current['question'] ) && ! empty( $current['answer'] ) ) {
			$qa_pairs[] = $current;
		}

		return $qa_pairs;
	}

	/**
	 * Extract Q&A pairs from HTML5 details/summary elements
	 * Common in Elementor accordion widgets
	 *
	 * @param string $content HTML content.
	 * @return array
	 */
	private static function extract_qa_from_details_elements( $content ) {
		$qa_pairs = array();
		
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );
		$details_elements = $xpath->query( '//details' );
		
		if ( ! $details_elements || $details_elements->length === 0 ) {
			return $qa_pairs;
		}
		
		// Check if there's an FAQ heading nearby
		$has_faq_heading = false;
		if ( $details_elements->length > 0 ) {
			$first_details = $details_elements->item( 0 );
			$previous_sibling = $first_details;
			$check_count = 0;
			
			while ( $check_count < 5 && $previous_sibling ) {
				$previous_sibling = $previous_sibling->previousSibling;
				if ( $previous_sibling && $previous_sibling->nodeType === XML_ELEMENT_NODE ) {
					$text = trim( $previous_sibling->textContent );
					if ( self::is_faq_heading( $text ) ) {
						$has_faq_heading = true;
						break;
					}
					$check_count++;
				}
			}
			
			if ( ! $has_faq_heading ) {
				$parent = $first_details->parentNode;
				while ( $parent && $parent->nodeType === XML_ELEMENT_NODE ) {
					$headings = $xpath->query( './/h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6', $parent );
					if ( $headings && $headings->length > 0 ) {
						foreach ( $headings as $heading ) {
							if ( self::is_faq_heading( trim( $heading->textContent ) ) ) {
								$has_faq_heading = true;
								break 2;
							}
						}
					}
					$parent = $parent->parentNode;
				}
			}
		}
		
		// Process each details element
		foreach ( $details_elements as $details ) {
			$summaries = $xpath->query( './/summary', $details );
			if ( ! $summaries || $summaries->length === 0 ) {
				continue;
			}
			
			$summary = $summaries->item( 0 );
			$question_text = trim( $summary->textContent );
			$question_text = preg_replace( '/\s+/', ' ', $question_text );
			$question_text = trim( $question_text );
			
			if ( empty( $question_text ) || strlen( $question_text ) < 5 ) {
				continue;
			}
			
			// Get answer content (all content in details except summary)
			$answer_parts = array();
			$child_nodes = $details->childNodes;
			foreach ( $child_nodes as $child ) {
				if ( $child->nodeType === XML_ELEMENT_NODE && $child->nodeName !== 'summary' ) {
					$text = trim( $child->textContent );
					if ( ! empty( $text ) && strlen( $text ) > 2 ) {
						$answer_parts[] = $text;
					}
				}
			}
			
			$answer_text = implode( ' ', $answer_parts );
			$answer_text = preg_replace( '/\s+/', ' ', $answer_text );
			$answer_text = trim( $answer_text );
			
			if ( ! empty( $question_text ) && ! empty( $answer_text ) && strlen( $answer_text ) >= 10 ) {
				$qa_pairs[] = array(
					'question' => self::sanitize_text( $question_text ),
					'answer'   => self::sanitize_text( $answer_text ),
				);
			}
		}
		
		// Only return if we have FAQ heading or multiple details
		if ( ! $has_faq_heading && count( $qa_pairs ) < 2 ) {
			return array();
		}

		return $qa_pairs;
	}

	/**
	 * Extract Q&A from HTML content with FAQ sections
	 *
	 * @param string $content HTML content.
	 * @return array
	 */
	private static function extract_qa_from_faq_html( $content ) {
		$qa_pairs = array();
		
		// Load HTML into DOMDocument
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
		libxml_clear_errors();

		$xpath = new DOMXPath( $dom );
		
		// Get all headings and paragraphs in document order (even if nested in divs, spans, etc.)
		$query = '//h1 | //h2 | //h3 | //h4 | //h5 | //h6 | //p';
		$elements = $xpath->query( $query );
		
		if ( ! $elements || $elements->length === 0 ) {
			return $qa_pairs;
		}
		
		$in_faq_section = false;
		$current_question = null;
		$answer_parts = array();
		$faq_heading_level = 0;
		
		// Process all elements in order to maintain context
		foreach ( $elements as $node ) {
			$node_name = strtolower( $node->nodeName );
			$node_text = trim( $node->textContent );
			
			// Skip empty elements
			if ( empty( $node_text ) ) {
				continue;
			}
			
			// Check if this is a heading
			if ( in_array( $node_name, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ), true ) ) {
				// Get heading level (1-6)
				$heading_level = (int) substr( $node_name, 1 );
				
				// Save any pending Q&A before processing heading
				if ( $current_question && ! empty( $answer_parts ) ) {
					$qa_pairs[] = array(
						'question' => self::sanitize_text( $current_question ),
						'answer'   => implode( ' ', $answer_parts ),
					);
					$current_question = null;
					$answer_parts = array();
				}
				
				// Check if this is an FAQ section heading
				if ( self::is_faq_heading( $node_text ) ) {
					$in_faq_section = true;
					$faq_heading_level = $heading_level;
					continue;
				}
				
				// If we're in FAQ section, check if this heading ends it or is a question
				if ( $in_faq_section ) {
					// A heading at same or higher level (lower number) ends the FAQ section
					if ( $heading_level <= $faq_heading_level ) {
						$in_faq_section = false;
						$faq_heading_level = 0;
					} else {
						// Sub-heading within FAQ section - treat as question
						if ( strlen( $node_text ) >= 5 ) {
							$current_question = $node_text;
							$answer_parts = array();
						}
					}
				}
			}
			
			// Check if this is a paragraph
			elseif ( 'p' === $node_name && $in_faq_section ) {
				// Check if this paragraph contains a question (must end with ?)
				if ( self::is_paragraph_question( $node_text ) ) {
					// Save previous Q&A if complete
					if ( $current_question && ! empty( $answer_parts ) ) {
						$qa_pairs[] = array(
							'question' => self::sanitize_text( $current_question ),
							'answer'   => implode( ' ', $answer_parts ),
						);
					}
					
					$current_question = $node_text;
					$answer_parts = array();
				}
				// If we have a current question and this is a non-empty paragraph, it's an answer
				elseif ( $current_question && ! empty( $node_text ) ) {
					$answer_parts[] = self::sanitize_text( $node_text );
				}
			}
		}
		
		// Don't forget the last Q&A pair
		if ( $current_question && ! empty( $answer_parts ) ) {
			$qa_pairs[] = array(
				'question' => self::sanitize_text( $current_question ),
				'answer'   => implode( ' ', $answer_parts ),
			);
		}

		return $qa_pairs;
	}

	/**
	 * Check if heading text indicates an FAQ section
	 *
	 * @param string $text Heading text.
	 * @return bool
	 */
	private static function is_faq_heading( $text ) {
		$text = strtolower( trim( $text ) );
		
		// Must be relatively short (not a paragraph)
		if ( strlen( $text ) > 100 ) {
			return false;
		}
		
		// FAQ section indicators - Multilingual support
		$faq_patterns = array(
			// English
			'faq',
			'faqs',
			'frequently asked questions',
			'frequently asked question',
			'common questions',
			'questions and answers',
			'q&a',
			'q & a',
			'questions',
			
			// Spanish
			'preguntas frecuentes',
			'preguntas más frecuentes',
			'preguntas comunes',
			'preguntas y respuestas',
			
			// French
			'questions fréquentes',
			'questions fréquemment posées',
			'foire aux questions',
			'questions courantes',
			'questions et réponses',
			
			// German
			'häufig gestellte fragen',
			'häufige fragen',
			'fragen und antworten',
			
			// Italian
			'domande frequenti',
			'domande più frequenti',
			'domande comuni',
			'domande e risposte',
			
			// Portuguese
			'perguntas frequentes',
			'perguntas mais frequentes',
			'perguntas comuns',
			'perguntas e respostas',
			
			// Dutch
			'veelgestelde vragen',
			'veel gestelde vragen',
			'veelgestelde vraag',
			
			// Polish
			'często zadawane pytania',
			'pytania i odpowiedzi',
			
			// Russian
			'часто задаваемые вопросы',
			'вопросы и ответы',
			
			// Swedish
			'vanliga frågor',
			'frågor och svar',
			
			// Danish
			'ofte stillede spørgsmål',
			'spørgsmål og svar',
			
			// Norwegian
			'ofte stilte spørsmål',
			'spørsmål og svar',
			
			// Finnish
			'usein kysytyt kysymykset',
			'kysymykset ja vastaukset',
			
			// Czech
			'často kladené otázky',
			'otázky a odpovědi',
			
			// Turkish
			'sık sorulan sorular',
			'sorular ve cevaplar',
		);
		
		// Allow developers to add custom patterns via filter
		$faq_patterns = apply_filters( 'schsmst_faq_heading_patterns', $faq_patterns );
		
		foreach ( $faq_patterns as $pattern ) {
			if ( stripos( $text, $pattern ) !== false ) {
				return true;
			}
		}
		
		return false;
	}

	/**
	 * Check if heading looks like a new section (to stop FAQ collection)
	 *
	 * @param string $text Heading text.
	 * @return bool
	 */
	private static function looks_like_section_heading( $text ) {
		$text = trim( $text );
		
		// Section headings are typically:
		// - Relatively short (under 80 chars)
		// - Don't end with punctuation
		// - Are title-cased or all caps
		
		if ( strlen( $text ) > 80 ) {
			return false;
		}
		
		// Common section heading patterns to stop FAQ collection
		$section_patterns = array(
			'conclusion',
			'summary',
			'about',
			'contact',
			'introduction',
			'overview',
			'getting started',
			'next steps',
			'final thoughts',
			'related',
		);
		
		$text_lower = strtolower( $text );
		foreach ( $section_patterns as $pattern ) {
			if ( stripos( $text_lower, $pattern ) !== false ) {
				return true;
			}
		}
		
		return false;
	}

	/**
	 * Detect Q:/A: format pairs
	 *
	 * @param string $content Post content.
	 * @return array
	 */
	private static function detect_qa_format( $content ) {
		$qa_pairs = array();
		
		// Strip HTML tags
		$text = wp_strip_all_tags( $content );
		
		// Split into lines
		$lines = preg_split( '/\r\n|\r|\n/', $text );
		
		$question = null;
		
		foreach ( $lines as $line ) {
			$line = trim( $line );
			
			if ( empty( $line ) ) {
				continue;
			}
			
			// Check for Q: pattern
			if ( preg_match( '/^Q(?:uestion)?[:\s]+(.+)$/i', $line, $matches ) ) {
				$question = trim( $matches[1] );
			}
			
			// Check for A: pattern
			if ( $question && preg_match( '/^A(?:nswer)?[:\s]+(.+)$/i', $line, $matches ) ) {
				$answer = trim( $matches[1] );
				
				if ( ! empty( $answer ) ) {
					$qa_pairs[] = array(
						'question' => self::sanitize_text( $question ),
						'answer'   => self::sanitize_text( $answer ),
					);
					$question = null;
				}
			}
		}

		return $qa_pairs;
	}

	/**
	 * Check if a paragraph text is a question
	 *
	 * @param string $text Paragraph text.
	 * @return bool
	 */
	private static function is_paragraph_question( $text ) {
		$text = trim( $text );
		
		// Must end with a question mark
		if ( ! preg_match( '/\?\s*$/', $text ) ) {
			return false;
		}
		
		// Must be between 5 and 250 characters
		if ( strlen( $text ) < 5 || strlen( $text ) > 250 ) {
			return false;
		}
		
		return true;
	}

	/**
	 * Sanitize text for schema
	 *
	 * @param string $text Text to sanitize.
	 * @return string
	 */
	private static function sanitize_text( $text ) {
		// Strip tags
		$text = wp_strip_all_tags( $text );
		
		// Decode HTML entities
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		
		// Remove extra whitespace
		$text = preg_replace( '/\s+/', ' ', $text );
		
		// Trim
		$text = trim( $text );
		
		return $text;
	}

	/**
	 * Remove duplicate questions
	 *
	 * @param array $qa_pairs Q&A pairs.
	 * @return array
	 */
	private static function deduplicate_questions( $qa_pairs ) {
		$seen = array();
		$unique = array();

		foreach ( $qa_pairs as $pair ) {
			$question_key = strtolower( trim( $pair['question'] ) );
			
			if ( ! isset( $seen[ $question_key ] ) ) {
				$seen[ $question_key ] = true;
				$unique[] = $pair;
			}
		}

		return $unique;
	}
}
